<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Node\Expression;

use Twig\Compiler;
use Twig\Node\Expression\Test\DefinedTest;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\Expression\Variable\LocalVariable;

/**
 * @internal
 */
final class CoalescedValueExpression extends AbstractExpression
{
    // Keep the variable shared between the write and read when the AST is cloned
    public function __construct(private LocalVariable $variable, int $lineno, ?AbstractExpression $value = null)
    {
        parent::__construct(null === $value ? [] : ['value' => $value], [], $lineno);
    }

    /**
     * Reads the parent of an attribute once, for its "defined" test and for its value.
     */
    public static function shareParent(DefinedTest $test, AbstractExpression $value): void
    {
        // a variable is cheap to read
        if (GetAttrExpression::class !== $value::class || $value->getNode('node') instanceof ContextVariable) {
            return;
        }

        $tested = $test->getNode('node');
        $lineno = $value->getTemplateLine();
        $variable = new LocalVariable(null, $lineno);
        $tested->setNode('node', new self($variable, $lineno, $tested->getNode('node')));
        $value->setNode('node', new self($variable, $lineno));
    }

    public function compile(Compiler $compiler): void
    {
        if (!$this->hasNode('value')) {
            // Release the value so it is not kept until the end of the template method
            $compiler
                ->raw('[')
                ->subcompile($this->variable)
                ->raw(', ')
                ->subcompile($this->variable)
                ->raw(' = null][0]');

            return;
        }

        $this->variable->setAttribute('name', $compiler->getVarName());
        $compiler
            ->raw('(')
            ->subcompile($this->variable)
            ->raw(' = ')
            ->subcompile($this->getNode('value'))
            ->raw(')');
    }
}
