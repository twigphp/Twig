<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Tests\Node\Expression\Binary;

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\Loader\ArrayLoader;
use Twig\Node\Expression\Binary\NullCoalesceBinary;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\Filter\EscapeFilter;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\NodeVisitor\NodeVisitorInterface;
use Twig\Test\NodeTestCase;

class NullCoalesceTest extends NodeTestCase
{
    public static function provideTests(): iterable
    {
        $left = new ContextVariable('foo', 1);
        $right = new ConstantExpression(2, 1);
        $node = new NullCoalesceBinary($left, $right, 1);

        $subclass = new class('foo', 1) extends ContextVariable {};
        $subclassNode = new NullCoalesceBinary($subclass, new ConstantExpression(2, 1), 1);

        return [
            [$node, "(// line 1\n\$context[\"foo\"] ?? 2)"],
            [$subclassNode, "((// line 1\narray_key_exists(\"foo\", \$context) && null !== (\$context[\"foo\"])) ? (\$context[\"foo\"]) : (2))"],
        ];
    }

    /**
     * @dataProvider provideEscapeArguments
     */
    #[DataProvider('provideEscapeArguments')]
    public function testEscapingStrategyFallback(array $arguments): void
    {
        $template = 'null-coalescing-'.implode('-', array_keys($arguments));
        $twig = new Environment(new ArrayLoader([$template => '{{ item.name ?? "fallback" }}']));
        $twig->addExtension(new class($arguments) extends AbstractExtension {
            public function __construct(private array $arguments)
            {
            }

            public function getNodeVisitors(): array
            {
                return [new class($this->arguments) implements NodeVisitorInterface {
                    public function __construct(private array $arguments)
                    {
                    }

                    public function enterNode(Node $node, Environment $env): Node
                    {
                        return $node;
                    }

                    public function leaveNode(Node $node, Environment $env): Node
                    {
                        if ($node instanceof EscapeFilter && $node->getAttribute('template_escaper')) {
                            $node->setNode('arguments', new Nodes($this->arguments));
                        }

                        return $node;
                    }

                    public function getPriority(): int
                    {
                        return 10;
                    }
                }];
            }
        });

        $this->assertSame('&lt;name&gt;', $twig->render($template, ['item' => ['name' => '<name>'], 'strategy' => 'html']));
        $this->assertSame('fallback', $twig->render($template, ['item' => ['name' => null], 'strategy' => 'html']));
    }

    public static function provideEscapeArguments(): iterable
    {
        yield 'dynamic strategy' => [[new ContextVariable('strategy', 1)]];
        yield 'named strategy' => [['strategy' => new ConstantExpression('html', 1)]];
        yield 'default strategy' => [[]];
    }
}
