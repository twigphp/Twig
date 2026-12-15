<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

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
use Twig\Node\BodyNode;
use Twig\Node\Expression\ArrayExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\Expression\Variable\LocalVariable;
use Twig\Node\MacroNode;
use Twig\Node\TextNode;
use Twig\Test\NodeTestCase;

class MacroTest extends NodeTestCase
{
    public function testConstructor(): void
    {
        $body = new BodyNode([new TextNode('foo', 1)]);
        $arguments = new ArrayExpression([new ContextVariable('foo', 1), new ConstantExpression(null, 1)], 1);
        $node = new MacroNode('foo', $body, $arguments, 1);

        $this->assertEquals($body, $node->getNode('body'));
        $this->assertEquals($arguments, $node->getNode('arguments'));
        $this->assertEquals('foo', $node->getAttribute('name'));
    }

    public function testStaticMacro(): void
    {
        $node = new MacroNode('zero', new BodyNode([new TextNode('0', 1)]), new ArrayExpression([], 1), 1);

        foreach ([true, false] as $useYield) {
            $compiler = $this->getCompiler(new Environment(new ArrayLoader(), ['use_yield' => $useYield]));
            $this->assertStringContainsString('return new Markup("0", $this->env->getCharset());', $compiler->compile($node)->getSource());
        }
    }

    public function testSuppressedTextIsNotReturned(): void
    {
        $text = new TextNode('hidden', 1);
        $text->setAttribute('is_output_suppressed', true);
        $node = new MacroNode('foo', new BodyNode([$text]), new ArrayExpression([], 1), 1);

        $this->assertStringNotContainsString('hidden', $this->getCompiler()->compile($node)->getSource());
    }

    private static function createNode(): MacroNode
    {
        $arguments = new ArrayExpression([
            new LocalVariable('foo', 1),
            new ConstantExpression(null, 1),
            new LocalVariable('bar', 1),
            new ConstantExpression('Foo', 1),
            new LocalVariable('_underscore', 1),
            new ConstantExpression(null, 1),
        ], 1);

        $body = new BodyNode([new TextNode('foo', 1), new TextNode('bar', 1)]);

        return new MacroNode('foo', $body, $arguments, 1);
    }

    public static function provideTests(): iterable
    {
        yield 'with use_yield = true' => [self::createNode(), <<<EOF
new \\Twig\\TwigMacro("foo", function (\$foo = null, \$bar = "Foo", \$_underscore = null, ...\$varargs): string|Markup {
    // line 1
    \$macros = \$this->macros;
    \$context = [
        "foo" => \$foo,
        "bar" => \$bar,
        "_underscore" => \$_underscore,
        "varargs" => \$varargs,
    ] + \$this->env->getGlobals();

    \$blocks = [];

    return ('' === \$tmp = implode('', iterator_to_array((function () use (&\$context, \$macros, \$blocks) {
        yield "foo";
        yield "bar";
        return; yield;
    })(), false))) ? '' : new Markup(\$tmp, \$this->env->getCharset());
}, ["foo" => true, "bar" => true, "_underscore" => true], false)
EOF, new Environment(new ArrayLoader(), ['use_yield' => true]),
        ];

        yield 'with use_yield = false' => [self::createNode(), <<<EOF
new \\Twig\\TwigMacro("foo", function (\$foo = null, \$bar = "Foo", \$_underscore = null, ...\$varargs): string|Markup {
    // line 1
    \$macros = \$this->macros;
    \$context = [
        "foo" => \$foo,
        "bar" => \$bar,
        "_underscore" => \$_underscore,
        "varargs" => \$varargs,
    ] + \$this->env->getGlobals();

    \$blocks = [];

    return ('' === \$tmp = \\Twig\\Extension\\CoreExtension::captureOutput((function () use (&\$context, \$macros, \$blocks) {
        yield "foo";
        yield "bar";
        return; yield;
    })())) ? '' : new Markup(\$tmp, \$this->env->getCharset());
}, ["foo" => true, "bar" => true, "_underscore" => true], false)
EOF, new Environment(new ArrayLoader(), ['use_yield' => false]),
        ];
    }
}
