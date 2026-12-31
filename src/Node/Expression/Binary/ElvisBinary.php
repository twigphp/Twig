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
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\CoalescedValueExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\NameExpression;
use Twig\Node\Expression\OperatorEscapeInterface;
use Twig\Node\Expression\Test\TrueTest;
use Twig\Node\Expression\Variable\LocalVariable;
use Twig\Node\Node;

final class ElvisBinary extends AbstractBinary implements OperatorEscapeInterface
{
    /**
     * @param AbstractExpression $left
     * @param AbstractExpression $right
     */
    public function __construct(Node $left, Node $right, int $lineno)
    {
        parent::__construct($left, $right, $lineno);

        // variables and constants are cheap to read, and the operands of nested conditionals are escaped one by one
        if ($left instanceof AbstractExpression && !$left instanceof NameExpression && !$left instanceof ConstantExpression && !$left instanceof OperatorEscapeInterface) {
            $leftLine = $left->getTemplateLine();
            $variable = new LocalVariable(null, $leftLine);
            $this->setNode('test', TrueTest::wrap(new CoalescedValueExpression($variable, $leftLine, $left)));
            $this->setNode('left', new CoalescedValueExpression($variable, $leftLine, storedValue: $left));

            return;
        }

        $this->setNode('test', TrueTest::wrap(clone $left));
        $left->setAttribute('always_defined', true);
    }

    public function compile(Compiler $compiler): void
    {
        $compiler
            ->raw('((')
            ->subcompile($this->getNode('test'))
            ->raw(') ? (')
            ->subcompile($this->getNode('left'))
            ->raw(') : (')
            ->subcompile($this->getNode('right'))
            ->raw('))')
        ;
    }

    public function operator(Compiler $compiler): Compiler
    {
        return $compiler->raw('?:');
    }

    public function getOperandNamesToEscape(): array
    {
        return ['left', 'right'];
    }
}
