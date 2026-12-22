<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Node\Expression;

use Twig\Compiler;
use Twig\Node\CoercesChildrenToStringInterface;

/**
 * Represents a value and the result of applying filters preserving its safety to it.
 *
 * @internal
 */
final class PreservedSafetyExpression extends AbstractExpression implements CoercesChildrenToStringInterface
{
    public function __construct(CoalescedValueExpression $value, AbstractExpression $filtered)
    {
        parent::__construct(['value' => $value, 'filtered' => $filtered], [], $filtered->getTemplateLine());
    }

    public function compile(Compiler $compiler): void
    {
        $compiler
            ->raw('\Twig\Runtime\EscaperRuntime::preserveSafety(')
            ->subcompile($this->getNode('value'))
            ->raw(', ')
            ->subcompile($this->getNode('filtered'))
            ->raw(')')
        ;
    }

    public function getStringCoercedChildNames(): array
    {
        // the filtered value is cast to string when the original one is a Markup instance
        return ['filtered'];
    }
}
