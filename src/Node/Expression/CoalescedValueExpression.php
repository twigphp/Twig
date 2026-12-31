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
use Twig\Node\Expression\Variable\LocalVariable;

/**
 * @internal
 */
final class CoalescedValueExpression extends AbstractExpression
{
    // Keep the variable shared between the write and read when the AST is cloned
    public function __construct(private LocalVariable $variable, int $lineno, ?AbstractExpression $value = null, private ?AbstractExpression $storedValue = null)
    {
        parent::__construct(null === $value ? [] : ['value' => $value], [], $lineno);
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

    /**
     * Returns the expression whose value is read back by this node, if known.
     */
    public function getStoredValue(): ?AbstractExpression
    {
        return $this->storedValue;
    }
}
