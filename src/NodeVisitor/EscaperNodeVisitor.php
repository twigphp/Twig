<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\NodeVisitor;

use Twig\Environment;
use Twig\Extension\EscaperExtension;
use Twig\Node\AutoEscapeNode;
use Twig\Node\BlockNode;
use Twig\Node\BlockReferenceNode;
use Twig\Node\CaptureNode;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\CoalescedValueExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\Filter\EscapeFilter;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\MacroReferenceExpression;
use Twig\Node\Expression\OperatorEscapeInterface;
use Twig\Node\Expression\PreservedSafetyExpression;
use Twig\Node\Expression\Variable\LocalVariable;
use Twig\Node\MacroNode;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\Node\PrintNode;
use Twig\Node\SetNode;
use Twig\Node\TextNode;
use Twig\NodeTraverser;
use Twig\TwigFilter;

/**
 * @author Fabien Potencier <fabien@symfony.com>
 *
 * @internal
 */
final class EscaperNodeVisitor implements NodeVisitorInterface
{
    private $statusStack = [];
    private $blocks = [];
    private $safeAnalysis;
    private $traverser;
    private $defaultStrategy = false;
    private bool $usesEscaper = false;

    public function __construct()
    {
        $this->safeAnalysis = new SafeAnalysisNodeVisitor();
    }

    public function enterNode(Node $node, Environment $env): Node
    {
        if ($node instanceof ModuleNode) {
            $this->defaultStrategy = false;
            if ($env->hasExtension(EscaperExtension::class) && $defaultStrategy = $env->getExtension(EscaperExtension::class)->getDefaultStrategy($node->getTemplateName())) {
                $this->defaultStrategy = $defaultStrategy;
            }
            $node->setAttribute('strategy', self::getBodyStrategy($node->getNode('body'), self::normalizeStrategy($this->defaultStrategy)));
            $this->blocks = [];
            $this->statusStack = $node->hasAttribute('autoescape') ? [$node->getAttribute('autoescape')] : [];
            $this->usesEscaper = false;
        } elseif ($node instanceof AutoEscapeNode) {
            $this->statusStack[] = $node->getAttribute('value');
        } elseif ($node instanceof BlockNode) {
            $this->statusStack[] = $this->blocks[$node->getAttribute('name')] ?? ($node->hasAttribute('autoescape') ? $node->getAttribute('autoescape') : $this->needEscaping());
        } elseif ($node instanceof MacroNode) {
            $this->statusStack[] = $node->hasAttribute('autoescape') ? $node->getAttribute('autoescape') : $this->needEscaping();
        }

        if ($node instanceof CaptureNode || $node instanceof MacroNode || ($node instanceof SetNode && $node->getAttribute('safe'))) {
            // captured content is only proven safe for the strategy it was captured under
            $node->setAttribute('strategy', self::normalizeStrategy($this->needEscaping()));
        }

        return $node;
    }

    public function leaveNode(Node $node, Environment $env): ?Node
    {
        if ($node instanceof ModuleNode) {
            $node->setAttribute('escaper', $this->usesEscaper);
            $this->defaultStrategy = false;
            $this->blocks = [];
        } elseif ($node instanceof FilterExpression) {
            if ($node instanceof EscapeFilter) {
                $this->useTemplateEscaper($node);
            }

            return $this->preEscapeFilterNode($node, $env);
        } elseif ($node instanceof PrintNode && false !== $type = $this->needEscaping()) {
            $expression = $node->getNode('expr');
            if ($expression instanceof OperatorEscapeInterface) {
                $this->escapeConditional($expression, $env, $type);
            } else {
                $node->setNode('expr', $this->escapeExpression($expression, $env, $type));
            }

            return $node;
        }

        if ($node instanceof AutoEscapeNode || $node instanceof BlockNode || $node instanceof MacroNode) {
            array_pop($this->statusStack);
        } elseif ($node instanceof BlockReferenceNode) {
            $this->blocks[$node->getAttribute('name')] = $this->needEscaping();
        }

        return $node;
    }

    /**
     * Returns the escaping strategy the whole body is produced with.
     *
     * A body entirely wrapped in an `autoescape` tag is produced with the strategy of
     * that tag, not with the default strategy of the environment.
     */
    private static function getBodyStrategy(Node $body, string|false $strategy): string|false
    {
        do {
            if ($body instanceof AutoEscapeNode) {
                $strategy = self::normalizeStrategy($body->getAttribute('value'));
                $body = $body->getNode('body');
            } else {
                $body = self::getOnlyStatement($body);
            }
        } while ($body);

        return $strategy;
    }

    /**
     * The legacy "{% autoescape true %}" strategy names no escaper, so it proves nothing.
     */
    private static function normalizeStrategy(mixed $strategy): string|false
    {
        return \is_string($strategy) ? $strategy : false;
    }

    /**
     * Returns the only statement of a group of statements, or null when there is not exactly one.
     */
    private static function getOnlyStatement(Node $node): ?Node
    {
        $only = null;
        foreach ($node as $name => $child) {
            if (!\is_int($name)) {
                // a node with named children, not a group of statements
                return null;
            }

            if ($child instanceof TextNode && '' === trim($child->getAttribute('data'))) {
                continue;
            }

            if ($only) {
                return null;
            }

            $only = $child;
        }

        return $only;
    }

    /**
     * @param AbstractExpression&OperatorEscapeInterface $expression
     */
    private function escapeConditional($expression, Environment $env, string $type): void
    {
        foreach ($expression->getOperandNamesToEscape() as $name) {
            /** @var AbstractExpression $operand */
            $operand = $expression->getNode($name);
            if ($operand instanceof OperatorEscapeInterface) {
                $this->escapeConditional($operand, $env, $type);
            } else {
                $expression->setNode($name, $this->escapeExpression($operand, $env, $type));
            }
        }
    }

    private function escapeExpression(AbstractExpression $expression, Environment $env, string $type): AbstractExpression
    {
        if ($this->isSafeFor($type, $expression, $env)) {
            return $expression;
        }

        return $this->getEscaperFilter($env, $type, $this->preserveSafety($expression, $env, $type));
    }

    /**
     * Lets the strategy of content returned by a call survive the filters preserving its safety.
     *
     * These filters return a plain string, and only the returned Markup instance knows the
     * strategy it was produced with. Variables are escaped after such filters, whatever they hold.
     */
    private function preserveSafety(AbstractExpression $expression, Environment $env, string $type): AbstractExpression
    {
        $filter = null;
        $value = $expression;
        while ($value instanceof FilterExpression && $this->preservesSafetyFor($type, $value, $env)) {
            $filter = $value;
            /** @var AbstractExpression $value */
            $value = $filter->getNode('node');
        }

        if (!$filter || !($value instanceof FunctionExpression || $value instanceof MacroReferenceExpression)) {
            return $expression;
        }

        $line = $value->getTemplateLine();
        $variable = new LocalVariable(null, $line);
        $filter->setNode('node', new CoalescedValueExpression($variable, $line));

        return new PreservedSafetyExpression(new CoalescedValueExpression($variable, $line, $value), $expression);
    }

    private function preservesSafetyFor(string $type, FilterExpression $expression, Environment $env): bool
    {
        $filter = $this->getFilter($expression, $env);
        if ($filter->getSafe($expression->getNode('arguments'))) {
            return false;
        }

        $preserved = SafeAnalysisNodeVisitor::addImpliedStrategies($filter->getPreservesSafety());

        return \in_array($type, $preserved, true) || \in_array('all', $preserved, true);
    }

    private function preEscapeFilterNode(FilterExpression $filter, Environment $env): FilterExpression
    {
        if (null === $type = $this->getFilter($filter, $env)->getPreEscape()) {
            return $filter;
        }

        /** @var AbstractExpression $node */
        $node = $filter->getNode('node');
        $filter->setNode('node', $this->escapeExpression($node, $env, $type));

        return $filter;
    }

    private function getFilter(FilterExpression $filter, Environment $env): TwigFilter
    {
        if ($filter->hasAttribute('twig_callable')) {
            return $filter->getAttribute('twig_callable');
        }

        // legacy
        return $env->getFilter($filter->getNode('filter', false)->getAttribute('value'));
    }

    private function isSafeFor(string $type, AbstractExpression $expression, Environment $env): bool
    {
        $safe = $this->safeAnalysis->getSafe($expression);

        if (!$safe) {
            if (null === $this->traverser) {
                $this->traverser = new NodeTraverser($env, [$this->safeAnalysis]);
            }

            $this->traverser->traverse($expression);
            $safe = $this->safeAnalysis->getSafe($expression);
        }

        return \in_array($type, $safe, true) || \in_array('all', $safe, true);
    }

    /**
     * @return string|false
     */
    private function needEscaping(): string|bool
    {
        if (\count($this->statusStack)) {
            return $this->statusStack[\count($this->statusStack) - 1];
        }

        return $this->defaultStrategy ?: false;
    }

    private function getEscaperFilter(Environment $env, string $type, AbstractExpression $node): FilterExpression
    {
        $line = $node->getTemplateLine();
        $filter = $env->getFilter('escape');
        $args = new Nodes([new ConstantExpression($type, $line), new ConstantExpression(null, $line), new ConstantExpression(true, $line)]);
        $class = $filter->getNodeClass();
        $expression = new $class($node, $filter, $args, $line);

        if ($expression instanceof EscapeFilter) {
            $this->useTemplateEscaper($expression);
        }

        return $expression;
    }

    private function useTemplateEscaper(EscapeFilter $filter): void
    {
        $filter->setAttribute('template_escaper', true);
        $this->usesEscaper = true;
    }

    public function getPriority(): int
    {
        return 0;
    }
}
