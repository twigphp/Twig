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
use Twig\Node\BlockReferenceNode;
use Twig\Node\Expression\BlockReferenceExpression;
use Twig\Node\Expression\CallExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\GetAttrExpression;
use Twig\Node\Expression\ParentExpression;
use Twig\Node\Expression\Variable\AssignContextVariable;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\ForNode;
use Twig\Node\IncludeNode;
use Twig\Node\Node;
use Twig\Node\PrintNode;
use Twig\Node\TextNode;
use Twig\Node\WithNode;
use Twig\Runtime\LoopContext;

/**
 * Tries to optimize the AST.
 *
 * This visitor is always the last registered one.
 *
 * You can configure which optimizations you want to activate via the
 * optimizer mode.
 *
 * @author Fabien Potencier <fabien@symfony.com>
 *
 * @internal
 */
final class OptimizerNodeVisitor implements NodeVisitorInterface
{
    public const OPTIMIZE_ALL = -1;
    public const OPTIMIZE_NONE = 0;
    public const OPTIMIZE_FOR = 2;

    /**
     * @var ForNode[]
     */
    private array $loops = [];
    /**
     * @var string[]
     */
    private array $loopsTargets = [];
    /**
     * @var list<array{Node, list<ForNode>, list<string>}>
     */
    private array $suspendedScopes = [];
    /**
     * @var list<Node>
     */
    private array $isolatedBodies = [];
    /**
     * The loop variables only read for an attribute that cannot recurse into the loop.
     *
     * @var \WeakMap<ContextVariable, true>
     */
    private \WeakMap $loopAttributeReads;

    /**
     * @param int $optimizers The optimizer mode
     */
    public function __construct(
        private int $optimizers = -1,
    ) {
        if ($optimizers > self::OPTIMIZE_FOR) {
            throw new \InvalidArgumentException(\sprintf('Optimizer mode "%s" is not valid.', $optimizers));
        }

        $this->loopAttributeReads = new \WeakMap();
    }

    public function enterNode(Node $node, Environment $env): Node
    {
        if (self::OPTIMIZE_FOR === (self::OPTIMIZE_FOR & $this->optimizers)) {
            $this->enterOptimizeFor($node);
        }

        return $node;
    }

    public function leaveNode(Node $node, Environment $env): Node
    {
        if (self::OPTIMIZE_FOR === (self::OPTIMIZE_FOR & $this->optimizers)) {
            $this->leaveOptimizeFor($node);
        }

        $node = $this->optimizePrintNode($node);

        return $node;
    }

    /**
     * Optimizes print nodes.
     *
     * It turns a printed constant into a text node, and lets a printed block
     * reference yield straight to the output instead of being collected into a
     * string first.
     */
    private function optimizePrintNode(Node $node): Node
    {
        if (!$node instanceof PrintNode) {
            return $node;
        }

        $exprNode = $node->getNode('expr');

        if ($exprNode instanceof ConstantExpression && \is_string($exprNode->getAttribute('value'))) {
            return new TextNode($exprNode->getAttribute('value'), $exprNode->getTemplateLine());
        }

        if (
            $exprNode instanceof BlockReferenceExpression
            || $exprNode instanceof ParentExpression
        ) {
            $exprNode->setAttribute('output', true);

            return $exprNode;
        }

        return $node;
    }

    /**
     * Optimizes "for" tag by removing the "loop" variable creation whenever possible.
     */
    private function enterOptimizeFor(Node $node): void
    {
        // the body of a "with" tag with "only" has no access to the loops around it
        if ($this->isolatedBodies && $node === $this->isolatedBodies[0]) {
            array_shift($this->isolatedBodies);
            $this->suspendScope($node, [], []);
        }

        if ($node instanceof WithNode && $node->getAttribute('only') && $node->hasNode('variables')) {
            array_unshift($this->isolatedBodies, $node->getNode('body'));
        }

        if ($node instanceof ForNode) {
            // disable the loop variable by default
            $node->setAttribute('with_loop', false);
            $node->setAttribute('with_recursion', false);
            array_unshift($this->loops, $node);
            array_unshift($this->loopsTargets, $node->getNode('value_target')->getAttribute('name'));
            array_unshift($this->loopsTargets, $node->getNode('key_target')->getAttribute('name'));

            return;
        }

        if ($this->loops && $node === $this->loops[0]->getNode('seq')) {
            // the sequence of a loop is evaluated in the scope enclosing the loop
            $this->suspendScope($node, \array_slice($this->loops, 1), \array_slice($this->loopsTargets, 2));
        } elseif ($this->loops && $this->loops[0]->hasNode('else') && $node === $this->loops[0]->getNode('else')) {
            // the targets of a loop are not defined in its "else" clause
            $this->suspendScope($node, $this->loops, \array_slice($this->loopsTargets, 2));
        }

        if (!$this->loops) {
            // we are outside a loop
            return;
        }

        // when do we need to add the loop variable back?

        // the loop variable is referenced for the current loop
        if ($node instanceof ContextVariable && 'loop' === $node->getAttribute('name')) {
            $node->setAttribute('always_defined', true);
            $this->addLoopToCurrent();

            // anything else than reading an attribute could end up calling loop()
            if (isset($this->loopAttributeReads[$node])) {
                unset($this->loopAttributeReads[$node]);
            } else {
                $this->loops[0]->setAttribute('with_recursion', true);
            }
        }

        // the loop variables can be read from the whole context
        elseif ($node instanceof ContextVariable
            && '_context' === $node->getAttribute('name')
            && !$node instanceof AssignContextVariable
            && !$node->isDefinedTestEnabled()
        ) {
            $this->addLoopToAll();
        }

        // optimize access to loop targets
        elseif ($node instanceof ContextVariable && \in_array($node->getAttribute('name'), $this->loopsTargets, true)) {
            $node->setAttribute('always_defined', true);
        }

        // block reference
        elseif ($node instanceof BlockReferenceNode || $node instanceof BlockReferenceExpression) {
            $this->addLoopToAll();
        }

        // include without the only attribute
        elseif ($node instanceof IncludeNode && !$node->getAttribute('only')) {
            $this->addLoopToAll();
        }

        // include function without the with_context=false parameter
        elseif ($node instanceof FunctionExpression
            && 'include' === $node->getAttribute('name')
            && (!$node->getNode('arguments')->hasNode('with_context')
                 || !$node->getNode('arguments')->getNode('with_context') instanceof ConstantExpression
                 || false !== $node->getNode('arguments')->getNode('with_context')->getAttribute('value')
            )
        ) {
            $this->addLoopToAll();
        } elseif ($node instanceof ParentExpression) {
            $this->addLoopToAll();
        }

        // the loop variable is referenced via an attribute
        elseif ($node instanceof GetAttrExpression
            && (!$node->getNode('attribute') instanceof ConstantExpression
                || 'parent' === $node->getNode('attribute')->getAttribute('value')
            )
            && (true === $this->loops[0]->getAttribute('with_loop')
             || ($node->getNode('node') instanceof ContextVariable
                 && 'loop' === $node->getNode('node')->getAttribute('name')
             )
            )
        ) {
            $this->addLoopToAll();
        }

        // reading an attribute of the loop variable cannot call loop()
        if ($node instanceof GetAttrExpression
            && $node->getNode('node') instanceof ContextVariable
            && 'loop' === $node->getNode('node')->getAttribute('name')
            && $node->getNode('attribute') instanceof ConstantExpression
            && self::isRecursionFreeLoopAttribute($node->getNode('attribute')->getAttribute('value'))
        ) {
            $this->loopAttributeReads[$node->getNode('node')] = true;
        }

        // code that receives the whole context could call loop()
        if ($node instanceof ParentExpression
            || ($node instanceof ContextVariable && '_context' === $node->getAttribute('name'))
            || ($node instanceof CallExpression && $node->hasAttribute('twig_callable') && $node->getAttribute('twig_callable')->needsContext())
        ) {
            $this->addRecursionToAll();
        }
    }

    /**
     * Optimizes "for" tag by removing the "loop" variable creation whenever possible.
     */
    private function leaveOptimizeFor(Node $node): void
    {
        if ($node instanceof ForNode) {
            array_shift($this->loops);
            array_shift($this->loopsTargets);
            array_shift($this->loopsTargets);
        }

        if ($this->suspendedScopes && $node === $this->suspendedScopes[0][0]) {
            [, $this->loops, $this->loopsTargets] = array_shift($this->suspendedScopes);
        }
    }

    /**
     * Replaces the loops and their targets until the given node is left.
     *
     * @param list<ForNode> $loops
     * @param list<string>  $loopsTargets
     */
    private function suspendScope(Node $node, array $loops, array $loopsTargets): void
    {
        array_unshift($this->suspendedScopes, [$node, $this->loops, $this->loopsTargets]);
        $this->loops = $loops;
        $this->loopsTargets = $loopsTargets;
    }

    private function addLoopToCurrent(): void
    {
        $this->loops[0]->setAttribute('with_loop', true);
    }

    private function addLoopToAll(): void
    {
        foreach ($this->loops as $loop) {
            $loop->setAttribute('with_loop', true);
            $loop->setAttribute('with_recursion', true);
        }
    }

    private static function isRecursionFreeLoopAttribute(mixed $name): bool
    {
        if (!\is_string($name) || 'parent' === $name) {
            return false;
        }

        return isset(LoopContext::GETTERS[$name]) || 'changed' === $name || 'cycle' === $name;
    }

    private function addRecursionToAll(): void
    {
        foreach ($this->loops as $loop) {
            $loop->setAttribute('with_recursion', true);
        }
    }

    public function getPriority(): int
    {
        return 255;
    }
}
