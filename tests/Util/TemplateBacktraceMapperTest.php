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

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\FilesystemLoader;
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
            ['class' => 'Foo', 'function' => 'count', 'file' => __DIR__.'/Fixtures/backtrace_mapper.html.twig', 'line' => $debugInfo[$compiledLine]],
            ['class' => $template::class, 'function' => 'doDisplay', 'file' => '/vendor/twig/twig/src/Template.php', 'line' => 388, 'object' => $template, 'template' => 'backtrace_mapper.html.twig'],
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

    public function testLeavesATraceWithoutTemplateAlone(): void
    {
        $trace = [['file' => '/app/src/Controller.php', 'line' => 20, 'function' => 'index']];

        $this->assertSame($trace, (new TemplateBacktraceMapper(new ArrayLoader()))->map($trace));
    }

    public function testMapsABacktraceCollectedInATemplate(): void
    {
        $twig = new Environment(new FilesystemLoader(__DIR__.'/Fixtures'), ['debug' => true]);
        $twig->addFunction(new \Twig\TwigFunction('trace', static fn () => (new TemplateBacktraceMapper($twig->getLoader()))->map(debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS))));
        $twig->setLoader(new ArrayLoader(['t.twig' => "a\n{% set t = trace() %}{{ t|filter(f => f.file == 't.twig')|length }}"]));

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
            ['function' => 'count', 'file' => __DIR__.'/Fixtures/backtrace_mapper.html.twig', 'line' => $debugInfo[$compiledLine]],
            ['class' => 'NotATemplate', 'function' => 'doDisplay', 'object' => $template],
        ], $mapped);
    }

    public function testMapsABacktraceCollectedWithObjects(): void
    {
        $twig = new Environment(new ArrayLoader(['t.twig' => "a\n{% set t = trace() %}{{ t|filter(f => f.file == 't.twig')|length }}"]), ['debug' => true]);
        $twig->addFunction(new \Twig\TwigFunction('trace', static fn () => (new TemplateBacktraceMapper($twig->getLoader()))->map(debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS | \DEBUG_BACKTRACE_PROVIDE_OBJECT))));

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
            ['class' => $class, 'function' => 'block_main', 'type' => '->', 'template' => 'backtrace_mapper.html.twig', 'block' => 'main'],
            ['class' => $class, 'function' => 'doDisplay', 'type' => '->', 'template' => 'backtrace_mapper.html.twig'],
            ['class' => 'Twig\\Template', 'function' => 'yield', 'type' => '->', 'object' => $template],
        ], $mapped);
    }
}
