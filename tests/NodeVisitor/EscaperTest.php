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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\Error;
use Twig\Error\SyntaxError;
use Twig\Extension\AbstractExtension;
use Twig\Loader\ArrayLoader;
use Twig\Markup;
use Twig\Node\EmbedNode;
use Twig\Node\EmptyNode;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\Node\PrintNode;
use Twig\NodeVisitor\NodeVisitorInterface;
use Twig\Token;
use Twig\TokenParser\AbstractTokenParser;
use Twig\TwigFilter;
use Twig\TwigFunction;

class EscaperTest extends TestCase
{
    /**
     * @dataProvider provideTemplates
     */
    #[DataProvider('provideTemplates')]
    public function testTemplatesFetchTheEscaperOnlyWhenTheyEscape(string|false $autoescape, string $template, int $escaperClasses, string $expected): void
    {
        $env = new Environment(new ArrayLoader(['index' => $template, 'embedded' => '{% block content %}{% endblock %}']), ['autoescape' => $autoescape]);

        $this->assertSame($escaperClasses, substr_count($env->compileSource($env->getLoader()->getSourceContext('index')), 'private \Twig\Runtime\EscaperRuntime $escaper;'));
        $this->assertSame($expected, $env->render('index', ['foo' => '<br>']));
    }

    public static function provideTemplates(): iterable
    {
        yield 'autoescaped print' => ['html', '{{ foo }}', 1, '&lt;br&gt;'];
        yield 'print marked as safe' => ['html', '{{ foo|raw }}', 0, '<br>'];
        yield 'autoescaping disabled' => [false, '{{ foo }}{# not autoescaped #}', 0, '<br>'];
        yield 'explicit escape filter' => [false, '{{ foo|e }}', 1, '&lt;br&gt;'];
        yield 'autoescape tag' => [false, '{% autoescape "html" %}{{ foo }}{% endautoescape %}', 1, '&lt;br&gt;'];
        yield 'escaping in an embedded template only' => [false, '{% embed "embedded" %}{% block content %}{{ foo|e }}{% endblock %}{% endembed %}', 1, '&lt;br&gt;'];
        yield 'autoescape tag around an embed tag' => [false, '{% autoescape "html" %}{% embed "embedded" %}{% block content %}{{ foo }}{% endblock %}{% endembed %}{% endautoescape %}', 1, '&lt;br&gt;'];
    }

    /**
     * @dataProvider provideProducedContent
     */
    #[DataProvider('provideProducedContent')]
    public function testFiltersPreservingSafetyKeepTheStrategyOfReturnedContentOnly(string $template, string $expected): void
    {
        $env = new Environment(new ArrayLoader(['index' => $template, 'widget' => '<b>{{ foo }}</b>']));
        $env->addFunction(new TwigFunction('render_widget', static function (Environment $env, string $foo): Markup {
            $template = $env->load('widget');

            return Markup::createForStrategy($template->render(['foo' => $foo]), 'UTF-8', $template->getDefaultEscapeStrategy());
        }, ['needs_environment' => true]));
        $env->addFunction(new TwigFunction('markup', static fn (): Markup => new Markup('<i>', 'UTF-8')));
        $env->addFilter(new TwigFilter('keep', static fn ($value, string $suffix = '') => $value.$suffix, ['preserves_safety' => ['html']]));

        $this->assertSame($expected, $env->render('index', ['foo' => '<br>', 'markup' => new Markup('<i>', 'UTF-8')]));
    }

    public static function provideProducedContent(): iterable
    {
        yield 'extension function' => ['{{ render_widget(foo) }}', '<b>&lt;br&gt;</b>'];
        yield 'extension function and filter' => ['{{ render_widget(foo)|keep }}', '<b>&lt;br&gt;</b>'];
        yield 'extension function and filters' => ['{{ render_widget(foo)|keep|keep }}', '<b>&lt;br&gt;</b>'];
        yield 'extension function and pre-escaping filter' => ['{{ render_widget(foo)|keep|nl2br }}', '<b>&lt;br&gt;</b>'];
        yield 'extension function with a filtered argument' => ['{{ render_widget(foo|keep)|keep }}', '<b>&lt;br&gt;</b>'];
        yield 'string' => ['{{ foo|keep }}{# string #}', '&lt;br&gt;'];
        yield 'markup variable' => ['{{ markup|keep(foo) }}', '&lt;i&gt;&lt;br&gt;'];
        yield 'markup returned by a function' => ['{{ markup()|keep(foo) }}', '&lt;i&gt;&lt;br&gt;'];
        yield 'captured content' => ['{% set content %}<i>{% endset %}{{ content|keep(foo) }}', '&lt;i&gt;&lt;br&gt;'];
        yield 'content captured without escaping' => ['{% autoescape false %}{% set content %}{{ foo }}{% endset %}{% endautoescape %}{{ content|keep }}', '&lt;br&gt;'];
    }

    public function testCompilationErrorInsideAnAutoescapeTagDoesNotAffectTheNextTemplate(): void
    {
        $env = new Environment(new ArrayLoader([
            'broken.html' => '{% autoescape false %}{{ foo|failing|nl2br }}{% endautoescape %}',
            'index.html' => '{{ foo }}',
            'index.txt' => '{{ foo }}',
        ]), ['autoescape' => 'name']);
        $env->addExtension(new class extends AbstractExtension {
            public function getFilters(): array
            {
                return [new TwigFilter('failing', static fn ($value) => $value, ['is_safe_callback' => static function (): array {
                    throw new \LogicException('Unable to compute the safety of the filter.');
                }])];
            }
        });

        try {
            $env->load('broken.html');
            $this->fail('Compiling the template should fail.');
        } catch (Error) {
        }

        $this->assertSame('<br>', $env->render('index.txt', ['foo' => '<br>']));
        $this->assertSame('&lt;br&gt;', $env->render('index.html', ['foo' => '<br>']));
    }

    public function testEscapeFilterAddedByALaterVisitorStillEscapes(): void
    {
        $env = new Environment(new ArrayLoader(['index' => '{{ "<br>" }}']), ['autoescape' => false]);
        $env->addExtension(new class extends AbstractExtension {
            public function getNodeVisitors(): array
            {
                return [new class implements NodeVisitorInterface {
                    public function enterNode(Node $node, Environment $env): Node
                    {
                        return $node;
                    }

                    public function leaveNode(Node $node, Environment $env): ?Node
                    {
                        if (!$node instanceof PrintNode) {
                            return $node;
                        }

                        $filter = $env->getFilter('escape');
                        $class = $filter->getNodeClass();

                        return new PrintNode(new $class($node->getNode('expr'), $filter, new Nodes([new ConstantExpression('html', 1)]), 1), 1);
                    }

                    public function getPriority(): int
                    {
                        return 10;
                    }
                }];
            }
        });

        $this->assertSame('&lt;br&gt;', $env->render('index'));
    }

    public function testTemplatesEmbeddedByAnotherTagUseTheStrategyOfTheEnclosingAutoescapeTag(): void
    {
        $env = new Environment(new ArrayLoader([
            'index' => "{% autoescape 'css' %}{% embedded %}{{ foo }}{% endembedded %}{% endautoescape %}",
        ]));
        $env->addTokenParser(new class extends AbstractTokenParser {
            public function parse(Token $token): Node
            {
                $stream = $this->parser->getStream();
                $stream->expect(Token::BLOCK_END_TYPE);
                $module = $this->parser->parse($stream, static fn (Token $token) => $token->test('endembedded'), true);
                $this->parser->embedTemplate($module);
                $stream->expect(Token::BLOCK_END_TYPE);

                return new EmbedNode($module->getTemplateName(), $module->getAttribute('index'), null, false, false, $token->getLine());
            }

            public function getTag(): string
            {
                return 'embedded';
            }
        });

        $this->assertSame('\3C br\3E ', $env->render('index', ['foo' => '<br>']));
    }

    public function testTemplatesCompiledWhileParsingAnAutoescapeTagKeepTheirOwnStrategy(): void
    {
        $env = new Environment(new ArrayLoader([
            'index' => '{% autoescape false %}{% load_other %}{% endautoescape %}',
            'other' => '{{ foo }}',
        ]));
        $env->addTokenParser(new class extends AbstractTokenParser {
            public function parse(Token $token): Node
            {
                $this->parser->getStream()->expect(Token::BLOCK_END_TYPE);
                $this->parser->getEnvironment()->load('other');

                return new EmptyNode($token->getLine());
            }

            public function getTag(): string
            {
                return 'load_other';
            }
        });

        $env->load('index');

        $this->assertSame('&lt;br&gt;', $env->render('other', ['foo' => '<br>']));
    }

    public function testSyntaxErrorInsideAnEmbedTagDoesNotAffectTheNextTemplate(): void
    {
        $env = new Environment(new ArrayLoader([
            'broken' => "{% autoescape false %}{% embed 'layout' %}{% block content %}{{ foo( }}{% endblock %}{% endembed %}{% endautoescape %}",
            'layout' => '{% block content %}{% endblock %}',
            'index' => "{% embed 'layout' %}{% block content %}{{ foo }}{% endblock %}{% endembed %}",
        ]));

        try {
            $env->load('broken');
            $this->fail('Compiling the template should fail.');
        } catch (SyntaxError) {
        }

        $this->assertSame('&lt;br&gt;', $env->render('index', ['foo' => '<br>']));
    }
}
