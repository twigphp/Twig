<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Tests\NodeVisitor;

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Node\Expression\BlockReferenceExpression;
use Twig\Node\Expression\ParentExpression;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\ForNode;
use Twig\Node\Node;
use Twig\NodeVisitor\OptimizerNodeVisitor;
use Twig\Source;

class OptimizerTest extends TestCase
{
    public function testConstructor(): void
    {
        $this->expectNotToPerformAssertions();

        new OptimizerNodeVisitor(OptimizerNodeVisitor::OPTIMIZE_FOR);
    }

    public function testRenderBlockOptimizer(): void
    {
        $env = new Environment(new ArrayLoader(), ['cache' => false, 'autoescape' => false]);

        $stream = $env->parse($env->tokenize(new Source('{{ block("foo") }}', 'index')));

        $node = $stream->getNode('body')->getNode(0);

        $this->assertInstanceOf(BlockReferenceExpression::class, $node);
        $this->assertTrue($node->getAttribute('output'));
    }

    public function testRenderParentBlockOptimizer(): void
    {
        $env = new Environment(new ArrayLoader(), ['cache' => false, 'autoescape' => false]);

        $stream = $env->parse($env->tokenize(new Source('{% extends "foo" %}{% block content %}{{ parent() }}{% endblock %}', 'index')));

        $node = $stream->getNode('blocks')->getNode('content')->getNode(0)->getNode('body');

        $this->assertInstanceOf(ParentExpression::class, $node);
        $this->assertTrue($node->getAttribute('output'));
    }

    public function testForVarOptimizer(): void
    {
        $env = new Environment(new ArrayLoader(), ['cache' => false, 'autoescape' => false]);

        $template = '{% for i, j in foo %}{{ loop.index }}{{ i }}{{ j }}{% endfor %}';
        $stream = $env->parse($env->tokenize(new Source($template, 'index')));

        foreach (['loop', 'i', 'j'] as $target) {
            $this->checkForVarConfiguration($stream, $target);
        }
    }

    public function checkForVarConfiguration(Node $node, $target): void
    {
        foreach ($node as $n) {
            if (ContextVariable::class === $n::class && $target === $n->getAttribute('name')) {
                $this->assertTrue($n->getAttribute('always_defined'));
            } else {
                $this->checkForVarConfiguration($n, $target);
            }
        }
    }

    #[DataProvider('getTestsForForLoopOptimizer')]
    public function testForLoopOptimizer($template, $expected): void
    {
        $env = new Environment(new ArrayLoader(), ['cache' => false]);

        $stream = $env->parse($env->tokenize(new Source($template, 'index')));

        foreach ($expected as $target => $withLoop) {
            $this->assertTrue($this->checkForLoopConfiguration($stream, $target, $withLoop), \sprintf('variable %s is %soptimized', $target, $withLoop ? 'not ' : ''));
        }
    }

    #[DataProvider('provideForLoopRecursionTests')]
    public function testForLoopRecursionOptimizer(string $template, array $expected): void
    {
        $env = new Environment(new ArrayLoader(), ['cache' => false]);

        $stream = $env->parse($env->tokenize(new Source($template, 'index')));

        $loops = [];
        $this->collectForLoops($stream, $loops);

        foreach ($expected as $target => $withRecursion) {
            $this->assertSame($withRecursion, $loops[$target]->getAttribute('with_recursion'), \sprintf('loop over %s', $target));
        }
    }

    public static function provideForLoopRecursionTests(): iterable
    {
        yield ['{% for i in foo %}{{ loop.index }}{% endfor %}', ['i' => false]];
        yield ['{% for i in foo %}{{ loop.cycle("odd", "even") }}{{ loop.changed(i) }}{{ loop.last ? loop.length }}{% endfor %}', ['i' => false]];
        yield ['{% for i in foo %}{{ loop.depth0 }}{{ loop.revindex0 }}{{ loop.previous }}{{ loop.next }}{% endfor %}', ['i' => false]];
        yield ['{% for i in foo %}{{ loop.parent.foo }}{% endfor %}', ['i' => true]];
        yield ['{% for i in foo %}{{ loop(i) }}{% endfor %}', ['i' => true]];
        yield ['{% for i in foo %}{{ loop.__invoke(i) }}{% endfor %}', ['i' => true]];
        yield ['{% for i in foo %}{% set l = loop %}{% endfor %}', ['i' => true]];
        yield ['{% for i in foo %}{{ loop.cycle(loop) }}{% endfor %}', ['i' => true]];
        yield ['{% for i in foo %}{{ loop.index }}{% include "foo" %}{% endfor %}', ['i' => true]];
        yield ['{% for i in foo %}{{ loop.index }}{% include "foo" only %}{% endfor %}', ['i' => false]];
        yield ['{% for i in foo %}{{ loop.index }}{{ include("foo") }}{% endfor %}', ['i' => true]];
        yield ['{% for i in foo %}{{ loop.index }}{{ _context|length }}{% endfor %}', ['i' => true]];
        yield ['{% for i in foo %}{{ block("bar") }}{% endfor %}', ['i' => true]];
        yield ['{% for i in foo %}{{ loop.index }}{% for j in foo %}{{ loop.index }}{% endfor %}{% endfor %}', ['i' => false, 'j' => false]];
        yield ['{% for i in foo %}{{ loop.index }}{% for j in foo %}{{ loop.parent.loop.index }}{% endfor %}{% endfor %}', ['i' => true, 'j' => true]];
        yield ['{% for i in foo %}{% for j in foo %}{{ loop(j) }}{% endfor %}{{ loop.index }}{% endfor %}', ['i' => false, 'j' => true]];
    }

    private function collectForLoops(Node $node, array &$loops): void
    {
        foreach ($node as $n) {
            if ($n instanceof ForNode) {
                $loops[$n->getNode('value_target')->getAttribute('name')] = $n;
            }

            $this->collectForLoops($n, $loops);
        }
    }

    public static function getTestsForForLoopOptimizer()
    {
        return [
            ['{% for i in foo %}{% endfor %}', ['i' => false]],

            ['{% for i in foo %}{{ loop.index }}{% endfor %}', ['i' => true]],

            ['{% for i in foo %}{% for j in foo %}{% endfor %}{% endfor %}', ['i' => false, 'j' => false]],

            ['{% for i in foo %}{% include "foo" %}{% endfor %}', ['i' => true]],

            ['{% for i in foo %}{% include "foo" only %}{% endfor %}', ['i' => false]],

            ['{% for i in foo %}{% include "foo" with { "foo": "bar" } only %}{% endfor %}', ['i' => false]],

            ['{% for i in foo %}{% include "foo" with { "foo": loop.index } only %}{% endfor %}', ['i' => true]],

            ['{% for i in foo %}{% for j in foo %}{{ loop.index }}{% endfor %}{% endfor %}', ['i' => false, 'j' => true]],

            ['{% for i in foo %}{% for j in foo %}{{ loop.parent.loop.index }}{% endfor %}{% endfor %}', ['i' => true, 'j' => true]],

            ['{% for i in foo %}{% for j in [loop.index] %}{% endfor %}{% endfor %}', ['i' => true, 'j' => false]],

            ['{% for i in foo %}{% for j in loop %}{% endfor %}{% endfor %}', ['i' => true, 'j' => false]],

            ['{% for i in foo %}{% set l = loop %}{% for j in foo %}{{ l.index }}{% endfor %}{% endfor %}', ['i' => true, 'j' => false]],

            ['{% for i in foo %}{% for j in foo %}{{ foo.parent.loop.index }}{% endfor %}{% endfor %}', ['i' => false, 'j' => false]],

            ['{% for i in foo %}{% for j in foo %}{{ loop["parent"].loop.index }}{% endfor %}{% endfor %}', ['i' => true, 'j' => true]],

            ['{% for i in foo %}{{ _context.i }}{% endfor %}', ['i' => true]],

            ['{% for i in foo %}{% for j in foo %}{% block foo %}{% endblock %}{% endfor %}{% endfor %}', ['i' => true, 'j' => true]],

            ['{% for i in foo %}{{ include("foo") }}{% endfor %}', ['i' => true]],

            ['{% for i in foo %}{{ include("foo", with_context = false) }}{% endfor %}', ['i' => false]],

            ['{% for i in foo %}{{ include("foo", with_context = true) }}{% endfor %}', ['i' => true]],

            ['{% for i in foo %}{{ include("foo", { "foo": "bar" }, with_context = false) }}{% endfor %}', ['i' => false]],

            ['{% for i in foo %}{{ include("foo", { "foo": loop.index }, with_context = false) }}{% endfor %}', ['i' => true]],
        ];
    }

    public function checkForLoopConfiguration(Node $node, $target, $withLoop)
    {
        foreach ($node as $n) {
            if ($n instanceof ForNode) {
                if ($target === $n->getNode('value_target')->getAttribute('name')) {
                    return $withLoop == $n->getAttribute('with_loop');
                }
            }

            $ret = $this->checkForLoopConfiguration($n, $target, $withLoop);
            if (null !== $ret) {
                return $ret;
            }
        }
    }
}
