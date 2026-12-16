<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Extra\Html\Tests\Node;

use Twig\Environment;
use Twig\Extra\Html\HtmlExtension;
use Twig\Extra\Html\Node\BlockExportExpression;
use Twig\Loader\ArrayLoader;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Nodes;
use Twig\Test\NodeTestCase;

class BlockExportExpressionTest extends NodeTestCase
{
    public static function provideTests(): iterable
    {
        $environment = new Environment(new ArrayLoader());
        $environment->addExtension(new HtmlExtension());
        $node = new BlockExportExpression($environment->getFunction('block_export'), new Nodes([new ConstantExpression('foo', 1)]), 1);

        yield [$node, '($this->extensions[\'Twig\Extra\Html\HtmlExtension\']->isExportingBlockData($this->env) ? $this->extensions[\'Twig\Extra\Html\HtmlExtension\']->exportBlockData("foo") : null)', $environment];
    }
}
