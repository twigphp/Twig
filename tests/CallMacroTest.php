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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\PhpUnit\ExpectDeprecationTrait;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\CoreExtension;
use Twig\Loader\ArrayLoader;
use Twig\MacroNamespace;
use Twig\Sandbox\SecurityNotAllowedMethodError;
use Twig\Sandbox\SecurityPolicy;
use Twig\Source;
use Twig\Template;

class CallMacroTest extends TestCase
{
    use ExpectDeprecationTrait;

    public function testCallMacroResolvesPositionalAndNamedArguments(): void
    {
        $template = $this->load([
            'index' => '{% macro greet(name, greeting = "Hello") %}{{ greeting }} {{ name }}{% endmacro %}',
        ]);

        $this->assertSame('Hello World', (string) $this->callMacro($template, 'greet', ['World']));
        $this->assertSame('Hi World', (string) $this->callMacro($template, 'greet', ['name' => 'World', 'greeting' => 'Hi']));
    }

    public function testMacroNamespaceOnlyExposesMacroOperations(): void
    {
        $template = $this->load(['index' => '{% macro greet(name) %}Hi {{ name }}{% endmacro %}']);
        $namespace = $template->getMacroNamespace();

        $this->assertSame(['__construct', 'has', 'call'], array_map(static fn (\ReflectionMethod $method): string => $method->getName(), (new \ReflectionClass($namespace))->getMethods(\ReflectionMethod::IS_PUBLIC)));
        $this->assertTrue($namespace->has('greet', []));
        $this->assertSame('Hi World', (string) $namespace->call('greet', ['World'], [], 1, new Source('', 'index')));
        $this->assertSame($namespace, $template->getMacroNamespace());
        $this->assertInstanceOf(MacroNamespace::class, $namespace);
    }

    public function testMacroNamespaceDoesNotBenefitFromTheTemplateSandboxExemption(): void
    {
        $policy = new SecurityPolicy();

        $this->expectException(SecurityNotAllowedMethodError::class);
        $this->expectExceptionMessage('Calling "call" method on a "Twig\\MacroNamespace" object is not allowed.');

        $policy->checkMethodAllowed($this->load(['index' => ''])->getMacroNamespace(), 'call');
    }

    public function testCallMacroLooksMacrosUpInParentTemplates(): void
    {
        $template = $this->load([
            'index' => '{% extends "parent" %}',
            'parent' => '{% macro greet(name) %}Hi {{ name }}{% endmacro %}',
        ]);

        $this->assertSame('Hi World', (string) $this->callMacro($template, 'greet', ['World']));
    }

    public function testLenientMacroCallReportsADeprecationAtTheCallSite(): void
    {
        $twig = new Environment(new ArrayLoader([
            'index' => "{% from _self import greet %}\n{% macro greet(name) %}{% endmacro %}\n{{ greet('a', 'b') }}",
        ]));

        $deprecations = $this->collectDeprecations(static fn (): string => $twig->render('index'));

        $this->assertSame([
            'Since twig/twig 3.29: Passing more arguments than the macro "greet" accepts is deprecated and will throw in Twig 4.0; declare a variadic argument ("...name") in the macro definition to accept extra arguments (in "index" at line 3).',
        ], $deprecations);
    }

    public function testCallingAMacroWithACaseMismatchedNameTriggersADeprecation(): void
    {
        $twig = new Environment(new ArrayLoader([
            'index' => "{% import _self as m %}\n{% macro greet(name = '') %}Hi {{ name }}{% endmacro %}\n{{ m.GREET('World') }}",
        ]));

        $output = null;
        $deprecations = $this->collectDeprecations(static function () use ($twig, &$output): void {
            $output = $twig->render('index');
        });

        $this->assertSame('Hi World', trim($output));
        $this->assertSame([
            'Since twig/twig 3.29: Calling the macro "greet" (defined in template "index") as "GREET" is deprecated; macro names will be case-sensitive in Twig 4.0.',
        ], $deprecations);
    }

    public function testCallMacroLooksCaseMismatchedMacrosUpInParentTemplates(): void
    {
        $template = $this->load([
            'index' => '{% extends "parent" %}',
            'parent' => '{% macro greet(name = "") %}Hi {{ name }}{% endmacro %}',
        ]);

        $output = null;
        $deprecations = $this->collectDeprecations(static function () use ($template, &$output): void {
            $output = (string) $template->getMacroNamespace()->call('Greet', ['World'], [], 1, new Source('', 'index'));
        });

        $this->assertSame('Hi World', $output);
        $this->assertSame([
            'Since twig/twig 3.29: Calling the macro "greet" (defined in template "parent") as "Greet" is deprecated; macro names will be case-sensitive in Twig 4.0.',
        ], $deprecations);
    }

    public function testHasMacroDeprecatesACaseMismatchedMatchOnly(): void
    {
        $template = $this->load(['index' => '{% macro greet(name) %}Hi {{ name }}{% endmacro %}']);

        $deprecations = $this->collectDeprecations(function () use ($template): void {
            $namespace = $template->getMacroNamespace();
            $this->assertTrue($namespace->has('greet', []));
            $this->assertTrue($namespace->has('GREET', []));
            $this->assertFalse($namespace->has('missing', []));
        });

        $this->assertSame([
            'Since twig/twig 3.29: Testing whether the macro "greet" (defined in template "index") is defined as "GREET" is deprecated; macro names will be case-sensitive in Twig 4.0 and this test will return false.',
        ], $deprecations, 'The "is defined" test must deprecate only a case-mismatched macro name.');
    }

    public function testCallMacroResolvesALegacyPrefixedNameWithADeprecation(): void
    {
        $template = $this->load(['index' => '{% macro greet(name = "") %}Hi {{ name }}{% endmacro %}']);

        $output = null;
        $deprecations = $this->collectDeprecations(static function () use ($template, &$output): void {
            $output = (string) $template->getMacroNamespace()->call('macro_greet', ['World'], [], 1, new Source('', 'index'));
        });

        $this->assertSame('Hi World', $output);
        $this->assertSame([
            'Since twig/twig 3.29: Calling the macro "greet" via the "macro_"-prefixed name "macro_greet" is deprecated; pass the bare macro name to "Twig\Node\Expression\MacroReferenceExpression" instead.',
        ], $deprecations);
    }

    public function testCallMacroPrefersAMacroActuallyNamedWithThePrefix(): void
    {
        $template = $this->load(['index' => '{% macro macro_greet(name = "") %}Prefixed {{ name }}{% endmacro %}{% macro greet(name = "") %}Bare {{ name }}{% endmacro %}']);

        $output = null;
        $deprecations = $this->collectDeprecations(static function () use ($template, &$output): void {
            $output = (string) $template->getMacroNamespace()->call('macro_greet', ['World'], [], 1, new Source('', 'index'));
        });

        $this->assertSame('Prefixed World', $output);
        $this->assertSame([], $deprecations);
    }

    public function testCallMacroThrowsWithThePrefixedNameWhenNeitherNameExists(): void
    {
        $template = $this->load(['index' => 'no macro here']);

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('Macro "macro_missing" is not defined in template "index"');

        $template->getMacroNamespace()->call('macro_missing', [], [], 1, new Source('', 'index'));
    }

    /**
     * @group legacy
     */
    #[Group('legacy')]
    public function testHasMacroResolvesALegacyPrefixedNameWithADeprecation(): void
    {
        $template = $this->load(['index' => '{% macro greet(name) %}Hi {{ name }}{% endmacro %}']);

        $this->expectDeprecation('Since twig/twig 3.29: Testing whether the macro "greet" is defined via the "macro_"-prefixed name "macro_greet" is deprecated; pass the bare macro name to "Twig\Node\Expression\MacroReferenceExpression" instead.');

        $namespace = $template->getMacroNamespace();
        $this->assertTrue($namespace->has('macro_greet', []));
        $this->assertFalse($namespace->has('macro_missing', []));
    }

    public function testCallMacroThrowsForAnUnknownMacro(): void
    {
        $template = $this->load(['index' => 'no macro here']);

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('Macro "missing" is not defined in template "index"');

        $template->getMacroNamespace()->call('missing', [], [], 1, new Source('', 'index'));
    }

    public function testRenderingABlockOnItsOwnReportsMacrosImportedInTheTemplateBody(): void
    {
        $template = $this->load([
            'index' => '{% import "macros" as helpers %}{% block field %}{{ helpers.label() }}{% endblock %}',
            'macros' => '{% macro label() %}label{% endmacro %}',
        ]);

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('Macros imported in the body of template "index" are not available because the body was not rendered; move the "import" or "from" tag inside the block or the macro that uses it in "index" at line 1.');

        $template->renderBlock('field', []);
    }

    public function testRenderingABlockOnItsOwnUsesMacrosImportedInTheBlock(): void
    {
        $template = $this->load([
            'index' => '{% block field %}{% import "macros" as helpers %}{{ helpers.label() }}{% endblock %}',
            'macros' => '{% macro label() %}label{% endmacro %}',
        ]);

        $this->assertSame('label', $template->renderBlock('field', []));
    }

    public function testCallingAMacroOnItsOwnReportsMacrosImportedInTheTemplateBody(): void
    {
        $template = $this->load([
            'index' => '{% from "macros" import label %}{% macro row() %}{{ label() }}{% endmacro %}',
            'macros' => '{% macro label() %}label{% endmacro %}',
        ]);

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('Macros imported in the body of template "index" are not available because the body was not rendered');

        $this->callMacro($template, 'row', []);
    }

    /**
     * @dataProvider provideConditionalImports
     */
    #[DataProvider('provideConditionalImports')]
    public function testMacrosImportedInARenderAreNotAvailableInTheNextOne(string $index): void
    {
        $template = $this->load([
            'index' => $index,
            'macros' => '{% macro label() %}label{% endmacro %}',
        ]);

        $this->assertSame('label', $template->render(['import' => true]));

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('Macros imported in the body of template "index" are not available because the body was not rendered');

        $template->render(['import' => false]);
    }

    public static function provideConditionalImports(): iterable
    {
        yield 'import used in a block' => ['{% if import %}{% import "macros" as helpers %}{% endif %}{% block field %}{{ helpers.label() }}{% endblock %}'];
        yield 'from used in the body' => ['{% if import %}{% from "macros" import label %}{% endif %}{{ label() }}'];
    }

    public function testRenderingABlockAfterTheBodyReportsMacrosImportedInTheTemplateBody(): void
    {
        $template = $this->load([
            'index' => '{% import "macros" as helpers %}{% block field %}{{ helpers.label() }}{% endblock %}',
            'macros' => '{% macro label() %}label{% endmacro %}',
        ]);

        $this->assertSame('label', $template->render([]));

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('Macros imported in the body of template "index" are not available because the body was not rendered');

        $template->renderBlock('field', []);
    }

    public function testCallingAMacroAfterTheBodyReportsMacrosImportedInTheTemplateBody(): void
    {
        $template = $this->load([
            'index' => '{% from "macros" import label %}{% macro row() %}{{ label() }}{% endmacro %}{{ _self.row() }}',
            'macros' => '{% macro label() %}label{% endmacro %}',
        ]);

        $this->assertSame('label', $template->render([]));

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('Macros imported in the body of template "index" are not available because the body was not rendered');

        $this->callMacro($template, 'row', []);
    }

    public function testANestedRenderOfTheSameTemplateKeepsTheMacrosImportedByTheEnclosingRender(): void
    {
        $template = $this->load([
            'index' => '{% import "macros" as helpers %}{% macro row(depth) %}{{ helpers.label() }}{{ depth }}{% endmacro %}{% block before %}{% if depth %}{{ include("index", {depth: depth - 1}) }}{% endif %}{% endblock %}{% block after %}{{ _self.row(depth) }}{% endblock %}',
            'macros' => '{% macro label() %}label{% endmacro %}',
        ]);

        $this->assertSame('label0label1', $template->render(['depth' => 1]));
    }

    public function testInterleavedRendersKeepTheirMacroImportsUntilTheLastOneEnds(): void
    {
        $twig = new Environment(new ArrayLoader([
            'index' => '{% import "macros" as helpers %}{% block first %}{{ helpers.label(name) }}{% endblock %}{% block second %}{{ helpers.label(name) }}{% endblock %}',
            'macros' => '{% macro label(name) %}[{{ name }}]{% endmacro %}',
        ]), ['use_yield' => true]);
        $drain = static function (\Generator $stream): string {
            for ($output = ''; $stream->valid(); $stream->next()) {
                $output .= $stream->current();
            }

            return $output;
        };

        $first = $twig->load('index')->stream(['name' => 'a']);
        $second = $twig->load('index')->stream(['name' => 'b']);

        $this->assertSame('[a]', (string) $first->current());
        $this->assertSame('[b]', (string) $second->current());

        $first->next();
        $this->assertSame('[a]', $drain($first));

        $second->next();
        $this->assertSame('[b]', $drain($second));
    }

    public function testDeprecatedCoreExtensionCallMacroAcceptsMacroNamespace(): void
    {
        $template = $this->load(['index' => '{% macro greet(name) %}Hi {{ name }}{% endmacro %}']);

        $this->assertSame('Hi Bob', (string) CoreExtension::callMacro($template->getMacroNamespace(), 'macro_greet', ['Bob'], 1, [], new Source('', 'index')));
    }

    private function callMacro(Template $template, string $name, array $arguments): mixed
    {
        return $template->getMacroNamespace()->call($name, $arguments, [], 1, new Source('', 'index'));
    }

    private function collectDeprecations(callable $fn): array
    {
        $deprecations = [];
        set_error_handler(static function ($type, $message) use (&$deprecations): bool {
            if (\E_USER_DEPRECATED === $type) {
                $deprecations[] = $message;

                return true;
            }

            return false;
        });

        try {
            $fn();
        } finally {
            restore_error_handler();
        }

        return $deprecations;
    }

    private function load(array $templates): Template
    {
        $twig = new Environment(new ArrayLoader($templates));

        return $twig->load('index')->unwrap($twig);
    }
}
