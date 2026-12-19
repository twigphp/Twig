<?php

namespace Twig\Tests\Node;

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Node\FlushNode;
use Twig\Test\NodeTestCase;

class FlushTest extends NodeTestCase
{
    public static function provideTests(): iterable
    {
        return [
            [new FlushNode(1), "// line 1\nyield new \\Twig\\Flush();\nflush();", new Environment(new ArrayLoader(), ['use_yield' => true])],
            [new FlushNode(1), "// line 1\nflush();", new Environment(new ArrayLoader(), ['use_yield' => false])],
        ];
    }
}
