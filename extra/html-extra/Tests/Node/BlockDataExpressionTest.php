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
use Twig\Extra\Html\Node\BlockDataExpression;
use Twig\Loader\ArrayLoader;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Nodes;
use Twig\Test\NodeTestCase;

class BlockDataExpressionTest extends NodeTestCase
{
    public static function provideTests(): iterable
    {
        $environment = new Environment(new ArrayLoader());
        $environment->addExtension(new HtmlExtension());
        $function = $environment->getFunction('block_data');

        $node = new BlockDataExpression($function, new Nodes([new ConstantExpression('foo', 1)]), 1);
        yield [$node, '$this->extensions[\'Twig\Extra\Html\HtmlExtension\']->renderBlockData($this->env, $this, "foo", $context, $blocks)', $environment];

        $node = new BlockDataExpression($function, new Nodes([new ConstantExpression('foo', 1), new ConstantExpression('bar.twig', 1)]), 1);
        yield [$node, '$this->extensions[\'Twig\Extra\Html\HtmlExtension\']->renderBlockData($this->env, $this->load("bar.twig", 1), "foo", $context)', $environment];

        $node = new BlockDataExpression($function, new Nodes([new ConstantExpression('foo', 1)]), 1);
        $node->enableDefinedTest();
        yield [$node, '$this->hasBlock((string) "foo", $context, $blocks)', $environment];
    }
}
