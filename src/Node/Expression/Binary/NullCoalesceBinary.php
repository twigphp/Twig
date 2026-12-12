<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Node\Expression\Binary;

use Twig\Compiler;
use Twig\Node\CheckToStringNode;
use Twig\Node\EmptyNode;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\BlockReferenceExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\Filter\EscapeFilter;
use Twig\Node\Expression\GetAttrExpression;
use Twig\Node\Expression\OperatorEscapeInterface;
use Twig\Node\Expression\Test\DefinedTest;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\Node;
use Twig\Runtime\EscaperRuntime;
use Twig\TwigTest;

final class NullCoalesceBinary extends AbstractBinary implements OperatorEscapeInterface
{
    /**
     * @param AbstractExpression $left
     * @param AbstractExpression $right
     */
    public function __construct(Node $left, Node $right, int $lineno)
    {
        parent::__construct($left, $right, $lineno);

        $test = new DefinedTest(clone $left, new TwigTest('defined', null, ['always_allowed_in_sandbox' => true]), new EmptyNode(), $left->getTemplateLine());
        $left->setAttribute('always_defined', true);
        $this->setNode('test', $test);

        if (!$left instanceof BlockReferenceExpression) {
            $this->setNode('unescaped_left', $left);
        }
    }

    public function compile(Compiler $compiler): void
    {
        if (ContextVariable::class === $this->getNode('left')::class) {
            parent::compile($compiler);

            return;
        }

        $compiler->raw('((')->subcompile($this->getNode('test'));

        if ($this->canCoalesceAfterEscaping($this->getNode('left'))) {
            $compiler
                ->raw(' ? (')
                ->subcompile($this->getNode('left'))
                ->raw(') : null) ?? (')
            ;
        } else {
            if ($this->hasNode('unescaped_left')) {
                $compiler->raw(' && null !== (')->subcompile($this->getNode('unescaped_left'))->raw(')');
            }

            $compiler
                ->raw(') ? (')
                ->subcompile($this->getNode('left'))
                ->raw(') : (')
            ;
        }

        $compiler->subcompile($this->getNode('right'))->raw('))');
    }

    private function canCoalesceAfterEscaping(Node $node): bool
    {
        if ($node instanceof CheckToStringNode) {
            return $this->canCoalesceAfterEscaping($node->getNode('expr'));
        }

        // Built-in autoescaping preserves null. Custom escapers may turn it into a string.
        if ($node instanceof EscapeFilter && $node->getAttribute('template_escaper')) {
            $arguments = $node->getNode('arguments');
            if (!$arguments->hasNode('0')) {
                return false;
            }

            $strategy = $arguments->getNode('0');

            return $strategy instanceof ConstantExpression
                && \in_array($strategy->getAttribute('value'), EscaperRuntime::NON_STRING_PASSTHROUGH_STRATEGIES, true)
                && $this->canCoalesceAfterEscaping($node->getNode('node'));
        }

        return GetAttrExpression::class === $node::class || ContextVariable::class === $node::class;
    }

    public function operator(Compiler $compiler): Compiler
    {
        return $compiler->raw('??');
    }

    public function getOperandNamesToEscape(): array
    {
        return ['left', 'right'];
    }
}
