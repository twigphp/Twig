<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Tests\Util;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\FilesystemLoader;
use Twig\Loader\LoaderInterface;
use Twig\Source;
use Twig\TwigFunction;
use Twig\Util\TemplateBacktraceMapper;

class TemplateBacktraceMapperTest extends TestCase
{
    public function testMapsACompiledTemplateFrameToItsSource(): void
    {
        $twig = new Environment(new FilesystemLoader(__DIR__.'/Fixtures'), ['debug' => true]);
        $template = $twig->load('backtrace_mapper.html.twig')->unwrap($twig);
        $debugInfo = $template->getDebugInfo();
        $compiledLine = array_key_first($debugInfo);
        $compiledFile = (new \ReflectionObject($template))->getFileName();

        $mapped = (new TemplateBacktraceMapper($twig->getLoader()))->map([
            ['class' => 'Foo', 'function' => 'count', 'file' => $compiledFile, 'line' => $compiledLine],
            ['class' => $template::class, 'function' => 'doDisplay', 'file' => '/vendor/twig/twig/src/Template.php', 'line' => 388, 'object' => $template],
            ['file' => '/app/src/Controller.php', 'line' => 20, 'function' => 'index'],
        ]);

        $this->assertSame([
            ['class' => 'Foo', 'function' => 'count', 'file' => __DIR__.'/Fixtures/backtrace_mapper.html.twig', 'line' => $debugInfo[$compiledLine], 'template' => 'backtrace_mapper.html.twig'],
            ['class' => $template::class, 'function' => 'doDisplay', 'file' => '/vendor/twig/twig/src/Template.php', 'line' => 388, 'object' => $template],
            ['file' => '/app/src/Controller.php', 'line' => 20, 'function' => 'index'],
        ], $mapped);
    }

    public function testResolvesThePathWithTheLoaderOutsideDebugMode(): void
    {
        $loader = new FilesystemLoader(__DIR__.'/Fixtures');
        $twig = new Environment($loader, ['debug' => false]);
        $template = $twig->load('backtrace_mapper.html.twig')->unwrap($twig);
        $debugInfo = $template->getDebugInfo();
        $compiledLine = array_key_first($debugInfo);
        $trace = [
            ['class' => 'Foo', 'function' => 'count', 'file' => (new \ReflectionObject($template))->getFileName(), 'line' => $compiledLine],
            ['class' => $template::class, 'function' => 'doDisplay'],
        ];

        $mapped = (new TemplateBacktraceMapper($loader))->map($trace);
        $this->assertSame(__DIR__.'/Fixtures/backtrace_mapper.html.twig', $mapped[0]['file']);
        $this->assertSame($debugInfo[$compiledLine], $mapped[0]['line']);
    }

    public function testFallsBackToTheNameWhenTheLoaderHasNoPath(): void
    {
        $loader = new ArrayLoader(['t.twig' => '{{ t }}']);
        $twig = new Environment($loader, ['debug' => false]);
        $template = $twig->load('t.twig')->unwrap($twig);
        $trace = [
            ['file' => (new \ReflectionObject($template))->getFileName(), 'line' => array_key_first($template->getDebugInfo()), 'function' => 'doDisplay'],
            ['class' => $template::class, 'function' => 'doDisplay'],
        ];

        $this->assertSame('t.twig', (new TemplateBacktraceMapper($loader))->map($trace)[0]['file']);
        $this->assertSame('t.twig', (new TemplateBacktraceMapper(new ArrayLoader()))->map($trace)[0]['file']);
    }

    /**
     * @dataProvider provideReentrantLoaders
     */
    #[DataProvider('provideReentrantLoaders')]
    public function testMapsBacktracesCollectedWhileResolvingAPath(bool $debug, bool $provideObject, string $path): void
    {
        $name = 'reentrant_'.(int) $debug.'_'.(int) $provideObject.'_'.('' === $path ? 'database' : 'file').'.twig';
        $source = new Source("first\n{{ query() }}", $name, $path);
        $flags = \DEBUG_BACKTRACE_IGNORE_ARGS | ($provideObject ? \DEBUG_BACKTRACE_PROVIDE_OBJECT : 0);
        $mapper = null;
        $nestedLocations = [];
        $loader = $this->createMock(LoaderInterface::class);
        $loader->method('getCacheKey')->willReturn($name);
        $loader->expects($this->exactly($debug && '' !== $path ? 1 : 2))->method('getSourceContext')->willReturnCallback(static function () use ($source, $flags, &$mapper, &$nestedLocations) {
            if (null !== $mapper) {
                foreach ($mapper->map(debug_backtrace($flags)) as $frame) {
                    if ($source->getName() === ($frame['file'] ?? null) && isset($frame['line'])) {
                        $nestedLocations[] = [$frame['file'], $frame['line']];
                    }
                }
            }

            return $source;
        });
        $twig = new Environment($loader, ['debug' => $debug]);
        $mapped = [];
        $twig->addFunction(new TwigFunction('query', static function () use ($flags, &$mapper, &$mapped) {
            $mapped = $mapper->map(debug_backtrace($flags));

            return 'ok';
        }));
        $template = $twig->load($name);
        $mapper = new TemplateBacktraceMapper($loader);

        for ($i = 0; $i < 2; ++$i) {
            $this->assertSame("first\nok", $template->render([]));
            $this->assertSame($path ?: $name, $mapped[0]['file']);
            $this->assertSame(2, $mapped[0]['line']);
        }
        $this->assertSame($debug && '' !== $path ? [] : [[$name, 2]], $nestedLocations);
    }

    public static function provideReentrantLoaders(): iterable
    {
        foreach ([false, true] as $debug) {
            foreach ([false, true] as $provideObject) {
                foreach (['', '/templates/reentrant.twig'] as $path) {
                    yield [$debug, $provideObject, $path];
                }
            }
        }
    }

    public function testResolvesAPathAfterALoaderException(): void
    {
        $twig = new Environment(new ArrayLoader(['retry.twig' => '{{ value }}']));
        $template = $twig->load('retry.twig')->unwrap($twig);
        $trace = [
            ['file' => (new \ReflectionObject($template))->getFileName(), 'line' => array_key_first($template->getDebugInfo())],
            ['class' => $template::class, 'function' => 'doDisplay'],
        ];
        $attempts = 0;
        $loader = $this->createMock(LoaderInterface::class);
        $loader->method('getSourceContext')->willReturnCallback(static function () use (&$attempts) {
            if (1 === ++$attempts) {
                throw new \RuntimeException('Loader failed.');
            }

            return new Source('', 'retry.twig', '/templates/retry.twig');
        });
        $mapper = new TemplateBacktraceMapper($loader);

        try {
            $mapper->map($trace);
            $this->fail('The loader exception should propagate.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Loader failed.', $e->getMessage());
        }

        $mapped = $mapper->map($trace);
        $this->assertSame('/templates/retry.twig', $mapped[0]['file']);
        $this->assertSame(1, $mapped[0]['line']);
    }

    public function testLeavesATraceWithoutTemplateAlone(): void
    {
        $trace = [['file' => '/app/src/Controller.php', 'line' => 20, 'function' => 'index']];

        $this->assertSame($trace, (new TemplateBacktraceMapper(new ArrayLoader()))->map($trace));
    }

    public function testMapsABacktraceCollectedInATemplate(): void
    {
        $twig = new Environment(new FilesystemLoader(__DIR__.'/Fixtures'), ['debug' => true]);
        $twig->addFunction(new TwigFunction('trace', static fn () => (new TemplateBacktraceMapper($twig->getLoader()))->map(debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS))));
        $twig->setLoader(new ArrayLoader(['t.twig' => "a\n{% set t = trace() %}{{ t|filter(f => f.file == 't.twig' and f.line is defined)|length }}"]));

        $this->assertSame("a\n1", $twig->render('t.twig'));
    }

    public function testMapsTheRightTemplateWhenSeveralTemplatesShareTheSameFile(): void
    {
        $twig = new Environment(new ArrayLoader(['a.twig' => '{{ a }}', 'b.twig' => '{{ b }}']), ['debug' => true, 'cache' => false]);
        $a = $twig->load('a.twig')->unwrap($twig);
        $b = $twig->load('b.twig')->unwrap($twig);
        $file = (new \ReflectionObject($a))->getFileName();
        $this->assertSame($file, (new \ReflectionObject($b))->getFileName());

        $trace = [
            ['file' => $file, 'line' => array_key_first($b->getDebugInfo()), 'function' => 'doDisplay'],
            ['class' => $b::class, 'function' => 'doDisplay'],
        ];

        $this->assertSame('b.twig', (new TemplateBacktraceMapper($twig->getLoader()))->map($trace)[0]['file']);
    }

    public function testUsesTheTemplateObjectWhenProvided(): void
    {
        $twig = new Environment(new FilesystemLoader(__DIR__.'/Fixtures'), ['debug' => true]);
        $template = $twig->load('backtrace_mapper.html.twig')->unwrap($twig);
        $debugInfo = $template->getDebugInfo();
        $compiledLine = array_key_first($debugInfo);
        $compiledFile = (new \ReflectionObject($template))->getFileName();

        // The class name is not a template class, so only the object can be used.
        $mapped = (new TemplateBacktraceMapper($twig->getLoader()))->map([
            ['function' => 'count', 'file' => $compiledFile, 'line' => $compiledLine],
            ['class' => 'NotATemplate', 'function' => 'doDisplay', 'object' => $template],
        ]);

        $this->assertSame([
            ['function' => 'count', 'file' => __DIR__.'/Fixtures/backtrace_mapper.html.twig', 'line' => $debugInfo[$compiledLine], 'template' => 'backtrace_mapper.html.twig'],
            ['class' => 'NotATemplate', 'function' => 'doDisplay', 'object' => $template],
        ], $mapped);
    }

    public function testMapsABacktraceCollectedWithObjects(): void
    {
        $twig = new Environment(new ArrayLoader(['t.twig' => "a\n{% set t = trace() %}{{ t|filter(f => f.file == 't.twig' and f.line is defined)|length }}"]), ['debug' => true]);
        $twig->addFunction(new TwigFunction('trace', static fn () => (new TemplateBacktraceMapper($twig->getLoader()))->map(debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS | \DEBUG_BACKTRACE_PROVIDE_OBJECT))));

        $this->assertSame("a\n1", $twig->render('t.twig'));
    }

    public function testAddsTheTemplateAndBlockNames(): void
    {
        $twig = new Environment(new FilesystemLoader(__DIR__.'/Fixtures'), ['debug' => true]);
        $template = $twig->load('backtrace_mapper.html.twig')->unwrap($twig);
        $class = $template::class;

        $mapped = (new TemplateBacktraceMapper($twig->getLoader()))->map([
            ['class' => $class, 'function' => 'block_main', 'type' => '->'],
            ['class' => $class, 'function' => 'doDisplay', 'type' => '->'],
            ['class' => 'Twig\\Template', 'function' => 'yield', 'type' => '->', 'object' => $template],
        ]);

        $this->assertSame([
            ['class' => $class, 'function' => 'block_main', 'type' => '->', 'template' => 'backtrace_mapper.html.twig', 'block' => 'main', 'file' => __DIR__.'/Fixtures/backtrace_mapper.html.twig'],
            ['class' => $class, 'function' => 'doDisplay', 'type' => '->'],
            ['class' => 'Twig\\Template', 'function' => 'yield', 'type' => '->', 'object' => $template],
        ], $mapped);
    }

    public function testPointsTemplateMethodFramesToTheBlockDeclaration(): void
    {
        $twig = new Environment(new ArrayLoader([
            'base.twig' => "<div>{% block body %}content{% endblock %}</div>\n",
        ]), ['debug' => true]);
        $template = $twig->load('base.twig')->unwrap($twig);
        $class = $template::class;

        $mapped = (new TemplateBacktraceMapper($twig->getLoader()))->map([
            ['class' => $class, 'function' => 'block_body', 'type' => '->'],
            ['class' => $class, 'function' => 'doDisplay', 'type' => '->'],
        ]);

        $this->assertSame('base.twig', $mapped[0]['file']);
        $this->assertSame(1, $mapped[0]['line']);
        $this->assertSame('body', $mapped[0]['block']);
        $this->assertArrayNotHasKey('line', $mapped[1]);
    }
}
