<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Tests;

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\PhpUnit\ExpectDeprecationTrait;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Flush;
use Twig\Loader\ArrayLoader;
use Twig\Template;
use Twig\TwigFunction;

class TemplateWrapperTest extends TestCase
{
    use ExpectDeprecationTrait;

    public function testUnwrapChecksTheEnvironment(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => 'content']));
        $wrapper = $twig->load('index');

        $this->assertInstanceOf(Template::class, $wrapper->unwrap($twig));

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('can only be used with the "Twig\\Environment" that created it');
        $wrapper->unwrap(new Environment(new ArrayLoader()));
    }

    /**
     * @group legacy
     */
    #[Group('legacy')]
    public function testUnwrapCanBeCalledWithoutArguments(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => 'content']));
        $wrapper = $twig->load('index');

        $this->expectDeprecation('Since twig/twig 3.30: Calling "Twig\TemplateWrapper::unwrap()" without arguments is deprecated, pass the Twig environment instead.');

        $this->assertInstanceOf(Template::class, $wrapper->unwrap());
    }

    public function testGetDefaultEscapeStrategy(): void
    {
        $twig = new Environment(new ArrayLoader(['index.js.twig' => 'content']), ['autoescape' => 'name']);

        $this->assertSame('js', $twig->load('index.js.twig')->getDefaultEscapeStrategy());
    }

    public function testHasGetBlocks(): void
    {
        $twig = new Environment(new ArrayLoader([
            'index' => '{% block foo %}{% endblock %}',
            'index_with_use' => '{% use "imported" %}{% block foo %}{% endblock %}',
            'index_with_extends' => '{% extends "extended" %}{% block foo %}{% endblock %}',
            'imported' => '{% block imported %}{% endblock %}',
            'extended' => '{% block extended %}{% endblock %}',
        ]));

        $wrapper = $twig->load('index');
        $this->assertTrue($wrapper->hasBlock('foo'));
        $this->assertFalse($wrapper->hasBlock('bar'));
        $this->assertEquals(['foo'], $wrapper->getBlockNames());

        $wrapper = $twig->load('index_with_use');
        $this->assertTrue($wrapper->hasBlock('foo'));
        $this->assertTrue($wrapper->hasBlock('imported'));
        $this->assertEquals(['imported', 'foo'], $wrapper->getBlockNames());

        $wrapper = $twig->load('index_with_extends');
        $this->assertTrue($wrapper->hasBlock('foo'));
        $this->assertTrue($wrapper->hasBlock('extended'));
        $this->assertEquals(['foo', 'extended'], $wrapper->getBlockNames());
    }

    public function testBlockIntrospectionIncludesGlobals(): void
    {
        $twig = new Environment(new ArrayLoader([
            'index' => '{% extends layout %}',
            'global_parent' => '{% block global %}{% endblock %}',
            'local_parent' => '{% block local %}{% endblock %}',
        ]));
        $twig->addGlobal('layout', 'global_parent');

        $wrapper = $twig->load('index');
        $this->assertTrue($wrapper->hasBlock('global'));
        $this->assertFalse($wrapper->hasBlock('local'));
        $this->assertSame(['global'], $wrapper->getBlockNames());

        $context = ['layout' => 'local_parent'];
        $this->assertTrue($wrapper->hasBlock('local', $context));
        $this->assertFalse($wrapper->hasBlock('global', $context));
        $this->assertSame(['local'], $wrapper->getBlockNames($context));
    }

    public function testStreamBlockIncludesGlobals(): void
    {
        $twig = new Environment(new ArrayLoader([
            'index' => '{% extends layout %}',
            'layout' => '{% block foo %}{{ foo }}{{ bar }}{% endblock %}',
        ]));
        $twig->addGlobal('layout', 'layout');
        $twig->addGlobal('bar', 'BAR');

        $streamed = '';
        foreach ($twig->load('index')->streamBlock('foo', ['foo' => 'FOO']) as $data) {
            $streamed .= $data;
        }

        $this->assertSame('FOOBAR', $streamed);
    }

    public function testStreamYieldsFlushMarker(): void
    {
        $twig = new Environment(new ArrayLoader([
            'index' => 'A{% flush %}{{ empty }}B{% include "included" %}{% block foo %}E{% flush %}F{% endblock %}',
            'included' => 'C{% flush %}D',
        ]), ['use_yield' => true]);
        $template = $twig->load('index');

        $chunks = iterator_to_array($template->stream(['empty' => '']), false);
        $this->assertSame('A', $chunks[0]);
        $this->assertInstanceOf(Flush::class, $chunks[1]);
        $this->assertSame('', $chunks[2]);
        $this->assertCount(3, array_filter($chunks, static fn ($chunk) => $chunk instanceof Flush));
        $this->assertSame('ABCDEF', implode('', $chunks));

        $chunks = iterator_to_array($template->streamBlock('foo'), false);
        $this->assertEquals(['E', new Flush(), 'F'], $chunks);

        $this->assertSame('ABCDEF', $template->render(['empty' => '']));
    }

    /**
     * @dataProvider provideDynamicParentFailures
     */
    #[DataProvider('provideDynamicParentFailures')]
    public function testDynamicParentFailuresAreWrapped(string $template, ?TwigFunction $function, string $previousException): void
    {
        $twig = new Environment(new ArrayLoader(['index' => $template]));
        if (null !== $function) {
            $twig->addFunction($function);
        }

        foreach ([
            'block introspection' => static fn () => $twig->load('index')->getBlockNames(),
            'rendering' => static fn () => $twig->render('index'),
        ] as $entryPoint => $call) {
            try {
                $call();
                $this->fail(\sprintf('Resolving the dynamic parent during %s must fail.', $entryPoint));
            } catch (RuntimeError $e) {
                $this->assertSame('index', $e->getSourceContext()->getName());
                $this->assertSame(1, $e->getTemplateLine());
                $this->assertInstanceOf($previousException, $e->getPrevious());
            }
        }
    }

    public function testDynamicParentTwigErrorsAreNotWrapped(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => '{% extends parent %}']));

        try {
            $twig->load('index')->getBlockNames(['parent' => 'missing']);
            $this->fail('Loading the dynamic parent must fail.');
        } catch (LoaderError $e) {
            $this->assertSame('index', $e->getSourceContext()->getName());
            $this->assertSame(1, $e->getTemplateLine());
            $this->assertNull($e->getPrevious());
        }
    }

    public static function provideDynamicParentFailures(): iterable
    {
        yield 'missing parent variable' => ['{% extends parent %}', null, \TypeError::class];
        yield 'exception thrown by parent expression' => ['{% extends boom() %}', new TwigFunction('boom', static function (): never { throw new \DomainException('kaboom'); }), \DomainException::class];
    }

    public function testBlockIntrospectionReportsTheExtendsLineForAMissingParent(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => "\n\n{% extends 'missing' %}"]));

        try {
            $twig->load('index')->hasBlock('foo');
            $this->fail('Introspecting a template with a missing parent must fail.');
        } catch (LoaderError $e) {
            $this->assertSame('Template "missing" is not defined.', $e->getRawMessage());
            $this->assertSame(3, $e->getTemplateLine());
        }
    }

    public function testRenderBlock(): void
    {
        $twig = new Environment(new ArrayLoader([
            'index' => '{% block foo %}{{ foo }}{{ bar }}{% endblock %}',
        ]));
        $twig->addGlobal('bar', 'BAR');

        $wrapper = $twig->load('index');
        $this->assertEquals('FOOBAR', $wrapper->renderBlock('foo', ['foo' => 'FOO']));
    }

    public function testDisplayBlock(): void
    {
        $twig = new Environment(new ArrayLoader([
            'index' => '{% block foo %}{{ foo }}{{ bar }}{% endblock %}',
        ]));

        $twig->addGlobal('bar', 'BAR');

        $wrapper = $twig->load('index');

        ob_start();
        $wrapper->displayBlock('foo', ['foo' => 'FOO']);

        $this->assertEquals('FOOBAR', ob_get_clean());
    }
}
