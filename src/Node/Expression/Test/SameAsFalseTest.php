<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Node\Expression\Test;

use Twig\Compiler;
use Twig\Node\Expression\TestExpression;

/**
 * Checks that an expression is the `false` boolean (`=== false` in PHP).
 */
final class SameAsFalseTest extends TestExpression
{
    public function compile(Compiler $compiler): void
    {
        $compiler
            ->raw('(false === ')
            ->subcompile($this->getNode('node'))
            ->raw(')')
        ;
    }

    public function getStringCoercedChildNames(): array
    {
        // `=== false` is strict, no coercion
        return [];
    }
}
