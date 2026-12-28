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
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Extension\AbstractExtension;
use Twig\Extension\EscaperExtension;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Node\Node;
use Twig\Node\TextNode;
use Twig\NodeVisitor\NodeVisitorInterface;
use Twig\Sandbox\SecurityNotAllowedFilterError;
use Twig\Sandbox\SecurityNotAllowedFunctionError;
use Twig\Sandbox\SecurityNotAllowedMethodError;
use Twig\Sandbox\SecurityNotAllowedTagError;
use Twig\Sandbox\SecurityNotAllowedTestError;
use Twig\Sandbox\SecurityPolicy;
use Twig\Token;
use Twig\TokenParser\AbstractTokenParser;
use Twig\TwigCallableInterface;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

class EnvironmentOptionsHashTest extends TestCase
{
    public function testResolvedAutoescapeStrategyIsPartOfTheTemplateClass(): void
    {
        $cache = $this->createCacheDirectory();
        $loader = new ArrayLoader(['index' => '{{ value }}']);

        try {
            $escaped = new Environment($loader, ['cache' => $cache, 'autoescape' => EnvironmentOptionsHashCallables::htmlStrategy(...)]);
            $unescaped = new Environment($loader, ['cache' => $cache, 'autoescape' => EnvironmentOptionsHashCallables::noAutoescapeStrategy(...)]);

            $this->assertNotSame($escaped->getTemplateClass('index'), $unescaped->getTemplateClass('index'));
            $this->assertSame('&lt;strong&gt;', $escaped->render('index', ['value' => '<strong>']));
            $this->assertSame('<strong>', $unescaped->render('index', ['value' => '<strong>']));
        } finally {
            FilesystemHelper::removeDir($cache);
        }
    }

    /**
     * @dataProvider provideStagedSandboxRegistrations
     */
    #[DataProvider('provideStagedSandboxRegistrations')]
    public function testStagedSandboxRegistrationIsPartOfTheTemplateClass(string $template, string $expected, \Closure $register, string $exception): void
    {
        $cache = $this->createCacheDirectory();
        $loader = new ArrayLoader(['index' => $template]);

        try {
            $allowed = $this->createSandboxedEnvironment($loader, $cache);
            $register($allowed, true);
            $denied = $this->createSandboxedEnvironment($loader, $cache);
            $register($denied, false);

            $this->assertNotSame($allowed->getTemplateClass('index'), $denied->getTemplateClass('index'));
            $this->assertSame($expected, $allowed->render('index'));

            $this->expectException($exception);
            $denied->render('index');
        } finally {
            FilesystemHelper::removeDir($cache);
        }
    }

    public static function provideStagedSandboxRegistrations(): iterable
    {
        yield 'function' => [
            '{{ safe_function() }}',
            'function',
            static fn (Environment $twig, bool $allowed) => $twig->addFunction(new TwigFunction('safe_function', static fn (): string => 'function', ['always_allowed_in_sandbox' => $allowed])),
            SecurityNotAllowedFunctionError::class,
        ];
        yield 'filter' => [
            '{{ "filter"|safe_filter }}',
            'FILTER',
            static fn (Environment $twig, bool $allowed) => $twig->addFilter(new TwigFilter('safe_filter', 'strtoupper', ['always_allowed_in_sandbox' => $allowed])),
            SecurityNotAllowedFilterError::class,
        ];
        yield 'test' => [
            '{{ 2 is safe_test ? "test" : "no" }}',
            'test',
            static fn (Environment $twig, bool $allowed) => $twig->addTest(new TwigTest('safe_test', static fn (int $value): bool => 0 === $value % 2, ['always_allowed_in_sandbox' => $allowed])),
            SecurityNotAllowedTestError::class,
        ];
        yield 'tag' => [
            '{% safe_tag %}',
            'tag',
            static fn (Environment $twig, bool $allowed) => $twig->addTokenParser(new EnvironmentOptionsHashTokenParser($allowed)),
            SecurityNotAllowedTagError::class,
        ];
    }

    public function testAutoescapeCallbackIsResolvedOncePerTemplate(): void
    {
        $invocations = 0;
        $twig = new Environment(new ArrayLoader(['callback_once' => '{{ value }}']), [
            'autoescape' => static function (string $name) use (&$invocations) {
                ++$invocations;

                return 1 === $invocations ? 'html' : false;
            },
        ]);

        $class = $twig->getTemplateClass('callback_once');

        $this->assertSame($class, $twig->getTemplateClass('callback_once'));
        $this->assertSame('&lt;strong&gt;', $twig->render('callback_once', ['value' => '<strong>']));
        $this->assertSame('&lt;strong&gt;', $twig->render('callback_once', ['value' => '<strong>']));
        $this->assertSame(1, $invocations);
    }

    public function testResolvedAutoescapeStrategiesAreBounded(): void
    {
        $invocations = 0;
        $extension = new EscaperExtension(static function (string $name) use (&$invocations) {
            ++$invocations;

            return 'strategy'.$name;
        });

        for ($i = 0; $i <= 1000; ++$i) {
            $extension->getDefaultStrategy((string) $i);
        }

        $this->assertSame('strategy1', $extension->getDefaultStrategy('1'));
        $this->assertSame('strategy1000', $extension->getDefaultStrategy('1000'));
        $this->assertSame(1001, $invocations);

        $this->assertSame('strategy0', $extension->getDefaultStrategy('0'));
        $this->assertSame(1002, $invocations);
    }

    /**
     * @dataProvider provideAutoescapeReconfigurations
     */
    #[DataProvider('provideAutoescapeReconfigurations')]
    public function testChangingDefaultAutoescapeStrategyInvalidatesResolvedStrategies(string|bool $initialStrategy, string|bool $updatedStrategy, string $initialOutput, string $updatedOutput): void
    {
        $twig = new Environment(new ArrayLoader(['index' => '{{ value }}']), ['autoescape' => $initialStrategy]);
        $extension = $twig->getExtension(EscaperExtension::class);

        $initialClass = $twig->getTemplateClass('index');
        $this->assertSame($initialOutput, $twig->render('index', ['value' => '<strong>']));

        $extension->setDefaultStrategy($updatedStrategy);

        $this->assertNotSame($initialClass, $twig->getTemplateClass('index'));
        $this->assertSame($updatedOutput, $twig->render('index', ['value' => '<strong>']));
    }

    public static function provideAutoescapeReconfigurations(): iterable
    {
        yield 'disabled to html' => [false, 'html', '<strong>', '&lt;strong&gt;'];
        yield 'html to disabled' => ['html', false, '&lt;strong&gt;', '<strong>'];
    }

    public function testSupportedAutoescapeStrategiesHaveDistinctTemplateClasses(): void
    {
        $loader = new ArrayLoader(['index' => '']);
        $classes = [];

        foreach ([false, '', 'false', 'b:0;', 'string:0:'] as $strategy) {
            $classes[] = (new Environment($loader, ['autoescape' => $strategy]))->getTemplateClass('index');
        }

        $this->assertCount(\count($classes), array_unique($classes));
    }

    /**
     * @dataProvider provideFalseyInvalidAutoescapeStrategies
     */
    #[DataProvider('provideFalseyInvalidAutoescapeStrategies')]
    public function testFalseyInvalidAutoescapeCallbackReturnPreservesDisabledAutoescape(mixed $strategy): void
    {
        $twig = new Environment(new ArrayLoader(['index' => '{{ value }}']), [
            'autoescape' => static fn (string $name): mixed => $strategy,
        ]);

        $this->assertMatchesRegularExpression('/^__TwigTemplate_[a-f0-9]+$/', $twig->getTemplateClass('index'));
        $this->assertSame('<strong>', $twig->render('index', ['value' => '<strong>']));
    }

    public static function provideFalseyInvalidAutoescapeStrategies(): iterable
    {
        yield 'null' => [null];
        yield 'integer' => [0];
        yield 'float' => [0.0];
        yield 'array' => [[]];
    }

    /**
     * @dataProvider provideTruthyInvalidAutoescapeStrategies
     */
    #[DataProvider('provideTruthyInvalidAutoescapeStrategies')]
    public function testTruthyInvalidAutoescapeCallbackReturnDoesNotFailTemplateClassResolution(mixed $strategy): void
    {
        $twig = new Environment(new ArrayLoader(['index' => '']), [
            'autoescape' => static fn (string $name): mixed => $strategy,
        ]);

        $this->assertMatchesRegularExpression('/^__TwigTemplate_[a-f0-9]+$/', $twig->getTemplateClass('index'));
    }

    public static function provideTruthyInvalidAutoescapeStrategies(): iterable
    {
        yield 'true' => [true];
        yield 'integer' => [1];
        yield 'float' => [1.0];
        yield 'array' => [[null]];
        yield 'object' => [new \stdClass()];
        yield 'closure' => [static fn () => null];
    }

    /**
     * @dataProvider provideInvalidAutoescapeStrategiesWithDifferentEffectiveValues
     */
    #[DataProvider('provideInvalidAutoescapeStrategiesWithDifferentEffectiveValues')]
    public function testInvalidAutoescapeStrategiesWithDifferentEffectiveValuesHaveDistinctTemplateClasses(mixed $falseyStrategy, mixed $truthyStrategy): void
    {
        $loader = new ArrayLoader(['index' => '']);
        $falsey = new Environment($loader, ['autoescape' => static fn (string $name): mixed => $falseyStrategy]);
        $truthy = new Environment($loader, ['autoescape' => static fn (string $name): mixed => $truthyStrategy]);

        $this->assertNotSame($falsey->getTemplateClass('index'), $truthy->getTemplateClass('index'));
    }

    public static function provideInvalidAutoescapeStrategiesWithDifferentEffectiveValues(): iterable
    {
        yield 'integer' => [0, 1];
        yield 'float' => [0.0, 1.0];
        yield 'array' => [[], [null]];
    }

    public function testLegacyTwigCallablesDoNotTriggerDeprecationsWhenBuildingSandboxSignature(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => '']));
        $twig->addExtension(new SandboxExtension(new SecurityPolicy(), true));
        $twig->addExtension(new EnvironmentOptionsHashLegacyCallableExtension());
        $deprecations = [];

        set_error_handler(static function (int $type, string $message) use (&$deprecations): bool {
            if (\E_USER_DEPRECATED === $type) {
                $deprecations[] = $message;
            }

            return true;
        });
        try {
            $class = $twig->getTemplateClass('index');
        } finally {
            restore_error_handler();
        }

        $this->assertMatchesRegularExpression('/^__TwigTemplate_[a-f0-9]+$/', $class);
        $this->assertSame([], $deprecations);
    }

    public function testSameClassExtensionSandboxRegistrationsArePartOfTheTemplateClass(): void
    {
        $cache = $this->createCacheDirectory();
        $loader = new ArrayLoader(['index' => '{% safe_tag %}{{ safe_function() }}{{ "filter"|safe_filter }}{{ 2 is safe_test ? "test" : "no" }}']);

        try {
            $allowed = $this->createSandboxedEnvironment($loader, $cache);
            $allowed->addExtension(new EnvironmentOptionsHashExtension(true));
            $denied = $this->createSandboxedEnvironment($loader, $cache);
            $denied->addExtension(new EnvironmentOptionsHashExtension(false));

            $this->assertNotSame($allowed->getTemplateClass('index'), $denied->getTemplateClass('index'));
            $this->assertSame('tagfunctionFILTERtest', $allowed->render('index'));

            $this->expectException(SecurityNotAllowedTagError::class);
            $denied->render('index');
        } finally {
            FilesystemHelper::removeDir($cache);
        }
    }

    /**
     * @dataProvider provideTemplatesUsingConfigurableCallables
     */
    #[DataProvider('provideTemplatesUsingConfigurableCallables')]
    public function testSameClassExtensionCallableParametersArePartOfTheSandboxedTemplateClass(string $template): void
    {
        $cache = $this->createCacheDirectory();
        $loader = new ArrayLoader(['index' => $template]);
        $value = new class {
            public function __toString(): string
            {
                return 'secret';
            }
        };

        try {
            $integer = $this->createSandboxedEnvironment($loader, $cache, ['configurable'], ['configurable'], false, ['configurable']);
            $integer->addExtension(new EnvironmentOptionsHashConfigurableExtension(static fn (?int $value) => $value));
            $string = $this->createSandboxedEnvironment($loader, $cache, ['configurable'], ['configurable'], false, ['configurable']);
            $string->addExtension(new EnvironmentOptionsHashConfigurableExtension(static fn (string $value) => $value));

            $this->assertNotSame($integer->getTemplateClass('index'), $string->getTemplateClass('index'));
            $this->assertSame('1', $integer->render('index', ['value' => 1]));

            $this->expectException(SecurityNotAllowedMethodError::class);
            $string->render('index', ['value' => $value]);
        } finally {
            FilesystemHelper::removeDir($cache);
        }
    }

    public static function provideTemplatesUsingConfigurableCallables(): iterable
    {
        yield 'function' => ['{{ configurable(value) }}'];
        yield 'filter' => ['{{ value|configurable }}'];
        yield 'test' => ['{{ value is configurable ? 1 : 0 }}'];
    }

    public function testSameClassExtensionSafetyIsPartOfTheSandboxedTemplateClass(): void
    {
        $cache = $this->createCacheDirectory();
        $loader = new ArrayLoader(['index' => '{{ configurable("<b>") }}']);

        try {
            $safe = $this->createSandboxedEnvironment($loader, $cache, ['escape'], ['configurable'], 'html');
            $safe->addExtension(new EnvironmentOptionsHashConfigurableExtension(static fn (string $value) => $value, ['is_safe' => ['html']]));
            $unsafe = $this->createSandboxedEnvironment($loader, $cache, ['escape'], ['configurable'], 'html');
            $unsafe->addExtension(new EnvironmentOptionsHashConfigurableExtension(static fn (string $value) => $value));

            $this->assertSame('<b>', $safe->render('index'));
            $this->assertSame('&lt;b&gt;', $unsafe->render('index'));
        } finally {
            FilesystemHelper::removeDir($cache);
        }
    }

    /**
     * @dataProvider provideConfigurableParserExtensions
     */
    #[DataProvider('provideConfigurableParserExtensions')]
    public function testSameClassExtensionTagsAndNodeVisitorsArePartOfTheSandboxedTemplateClass(string $template, AbstractExtension $first, AbstractExtension $second, string $firstOutput, string $secondOutput): void
    {
        $cache = $this->createCacheDirectory();
        $loader = new ArrayLoader(['index' => $template]);

        try {
            $firstTwig = $this->createSandboxedEnvironment($loader, $cache);
            $firstTwig->addExtension($first);
            $secondTwig = $this->createSandboxedEnvironment($loader, $cache);
            $secondTwig->addExtension($second);

            $this->assertSame($firstOutput, $firstTwig->render('index'));
            $this->assertSame($secondOutput, $secondTwig->render('index'));
        } finally {
            FilesystemHelper::removeDir($cache);
        }
    }

    public static function provideConfigurableParserExtensions(): iterable
    {
        yield 'tag' => [
            '{% safe_tag %}',
            new EnvironmentOptionsHashConfigurableParserExtension([new EnvironmentOptionsHashTokenParser(true)]),
            new EnvironmentOptionsHashConfigurableParserExtension([new EnvironmentOptionsHashOtherTokenParser()]),
            'tag',
            'other tag',
        ];
        yield 'node visitor' => [
            'configurable visitor',
            new EnvironmentOptionsHashConfigurableParserExtension(),
            new EnvironmentOptionsHashConfigurableParserExtension([], [new EnvironmentOptionsHashUppercaseNodeVisitor()]),
            'configurable visitor',
            'CONFIGURABLE VISITOR',
        ];
    }

    public function testSameClassExtensionCallablesDoNotChangeTheTemplateClassWithoutSandbox(): void
    {
        $loader = new ArrayLoader(['index' => '{{ configurable(1) }}']);
        $integer = new Environment($loader);
        $integer->addExtension(new EnvironmentOptionsHashConfigurableExtension(static fn (?int $value) => $value));
        $string = new Environment($loader);
        $string->addExtension(new EnvironmentOptionsHashConfigurableExtension(static fn (string $value) => $value));

        $this->assertSame($integer->getTemplateClass('index'), $string->getTemplateClass('index'));
    }

    public function testUnrelatedCallableIdentityDoesNotChangeTheTemplateClass(): void
    {
        $cache = $this->createCacheDirectory();
        $loader = new ArrayLoader(['index' => '{{ dynamic() }} {{ "<b>"|safe_upper }}']);

        try {
            $first = $this->createSandboxedEnvironment($loader, $cache, ['safe_upper', 'escape'], ['dynamic'], 'html');
            $first->addFunction(new TwigFunction('dynamic', static fn (): string => 'first'));
            $first->addFilter(new TwigFilter('safe_upper', 'strtoupper', ['is_safe_callback' => static fn (Node $arguments): array => ['html']]));

            $second = $this->createSandboxedEnvironment($loader, $cache, ['safe_upper', 'escape'], ['dynamic'], 'html');
            $second->addFunction(new TwigFunction('dynamic', static fn (): string => 'second'));
            $second->addFilter(new TwigFilter('safe_upper', 'strtoupper', ['is_safe_callback' => static fn (Node $arguments): array => ['html']]));

            $this->assertSame($first->getTemplateClass('index'), $second->getTemplateClass('index'));
            $this->assertSame('first <B>', $first->render('index'));
            $this->assertSame('second <B>', $second->render('index'));
        } finally {
            FilesystemHelper::removeDir($cache);
        }
    }

    /**
     * @dataProvider provideDirectCallableTargets
     */
    #[DataProvider('provideDirectCallableTargets')]
    public function testStagedDirectCallableTargetsArePartOfTheTemplateClass(\Closure|string $first, \Closure|string $second): void
    {
        $loader = new ArrayLoader(['index' => '{{ change_case("Word") }}']);
        $lower = new Environment($loader);
        $lower->addFunction(new TwigFunction('change_case', $first));
        $upper = new Environment($loader);
        $upper->addFunction(new TwigFunction('change_case', $second));

        $this->assertSame('word', $lower->render('index'));
        $this->assertSame('WORD', $upper->render('index'));
    }

    public static function provideDirectCallableTargets(): iterable
    {
        yield 'named PHP functions' => ['strtolower', 'strtoupper'];
        yield 'first-class static method callables' => [EnvironmentOptionsHashCallables::lower(...), EnvironmentOptionsHashCallables::upper(...)];
    }

    public function testNamedFunctionAndFirstClassCallableCanAcceptDifferentArguments(): void
    {
        $loader = new ArrayLoader(['index' => '{{ numbers(low: 1, high: 3)|join(",") }}']);
        $named = new Environment($loader);
        $named->addFunction(new TwigFunction('numbers', 'range'));
        $firstClass = new Environment($loader);
        $firstClass->addFunction(new TwigFunction('numbers', \range(...)));

        $this->assertSame('1,2,3', $named->render('index'));
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Value for argument "start" is required');
        $firstClass->render('index');
    }

    public function testLoadingAnUnrelatedTemplateDoesNotAutoloadNamedTargets(): void
    {
        $class = __NAMESPACE__.'\\EnvironmentOptionsHashUnusedRuntime';
        $autoloaded = [];
        $autoload = static function (string $name) use (&$autoloaded, $class): void {
            if ($class === $name) {
                $autoloaded[] = $name;
            }
        };
        $twig = new Environment(new ArrayLoader(['index' => 'plain text']));
        $twig->addFunction(new TwigFunction('unused', [$class, 'label']));

        spl_autoload_register($autoload);
        try {
            $this->assertSame('plain text', $twig->render('index'));
            $this->assertSame([], $autoloaded);
        } finally {
            spl_autoload_unregister($autoload);
        }
    }

    /**
     * @dataProvider provideStagedDefinitionsThatChangeTheCompiledCode
     */
    #[DataProvider('provideStagedDefinitionsThatChangeTheCompiledCode')]
    public function testStagedDefinitionsArePartOfTheTemplateClass(string $template, \Closure $register, string $first, string $second): void
    {
        $loader = new ArrayLoader(['index' => $template]);
        $firstTwig = new Environment($loader, ['autoescape' => 'html']);
        $register($firstTwig, true);
        $secondTwig = new Environment($loader, ['autoescape' => 'html']);
        $register($secondTwig, false);

        $this->assertNotSame($firstTwig->getTemplateClass('index'), $secondTwig->getTemplateClass('index'));
        $this->assertSame($first, $firstTwig->render('index', ['value' => '<b>']));
        $this->assertSame($second, $secondTwig->render('index', ['value' => '<b>']));
    }

    public static function provideStagedDefinitionsThatChangeTheCompiledCode(): iterable
    {
        yield 'is_safe of a filter' => [
            '{{ value|mark }}',
            static fn (Environment $twig, bool $safe) => $twig->addFilter(new TwigFilter('mark', 'trim', $safe ? ['is_safe' => ['html']] : [])),
            '<b>',
            '&lt;b&gt;',
        ];
        yield 'is_safe of a function' => [
            '{{ markup() }}',
            static fn (Environment $twig, bool $safe) => $twig->addFunction(new TwigFunction('markup', static fn (): string => '<b>', $safe ? ['is_safe' => ['html']] : [])),
            '<b>',
            '&lt;b&gt;',
        ];
        yield 'pre_escape of a filter' => [
            '{{ value|mark }}',
            static fn (Environment $twig, bool $preEscape) => $twig->addFilter(new TwigFilter('mark', 'trim', ['is_safe' => ['html']] + ($preEscape ? ['pre_escape' => 'html'] : []))),
            '&lt;b&gt;',
            '<b>',
        ];
        yield 'needs_environment of a function' => [
            '{{ first_argument() }}',
            static fn (Environment $twig, bool $needsEnvironment) => $twig->addFunction(new TwigFunction('first_argument', static fn ($argument = null): string => get_debug_type($argument), ['needs_environment' => $needsEnvironment])),
            Environment::class,
            'null',
        ];
    }

    public function testStagedWildcardRegistrationOrderIsPartOfTheTemplateClass(): void
    {
        $loader = new ArrayLoader(['index' => '{{ greet_world() }}']);
        $prefix = new TwigFunction('greet_*', static fn (string $part): string => 'hello '.$part);
        $suffix = new TwigFunction('*_world', static fn (string $part): string => $part.' world');

        $prefixFirst = new Environment($loader);
        $prefixFirst->addFunction($prefix);
        $prefixFirst->addFunction($suffix);
        $suffixFirst = new Environment($loader);
        $suffixFirst->addFunction($suffix);
        $suffixFirst->addFunction($prefix);

        $this->assertSame('hello world', $prefixFirst->render('index'));
        $this->assertSame('greet world', $suffixFirst->render('index'));
    }

    public function testParameterTypesOfStagedCallablesArePartOfTheTemplateClass(): void
    {
        $cache = $this->createCacheDirectory();
        $loader = new ArrayLoader(['index' => '{{ value|show }}']);

        try {
            $int = $this->createSandboxedEnvironment($loader, $cache, ['show']);
            $int->addFilter(new TwigFilter('show', static fn (int $value): string => (string) $value));
            $string = $this->createSandboxedEnvironment($loader, $cache, ['show']);
            $string->addFilter(new TwigFilter('show', static fn (string $value): string => $value));

            $this->assertNotSame($int->getTemplateClass('index'), $string->getTemplateClass('index'));
            $this->assertSame('1', $int->render('index', ['value' => 1]));

            $this->expectException(SecurityNotAllowedMethodError::class);
            $string->render('index', ['value' => new EnvironmentOptionsHashStringable()]);
        } finally {
            FilesystemHelper::removeDir($cache);
        }
    }

    public function testLoadingAnUnrelatedTemplateDoesNotEvaluateParameterDefaults(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => 'plain text']));
        $twig->addFunction(new TwigFunction('unused', static fn (EnvironmentOptionsHashUnusedDefault $value = new EnvironmentOptionsHashUnusedDefault()): string => 'unused'));

        $this->assertSame('plain text', $twig->render('index'));
    }

    public function testStagingADefinitionChangesTheTemplateClass(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => '{{ "<b>"|mark }}']), ['autoescape' => 'html']);
        $classes = [$twig->getTemplateClass('index')];

        $twig->addFilter(new TwigFilter('mark', 'trim'));
        $classes[] = $twig->getTemplateClass('index');
        $twig->addFunction(new TwigFunction('markup', 'trim'));
        $classes[] = $twig->getTemplateClass('index');
        $twig->addTest(new TwigTest('marked', 'is_string'));
        $classes[] = $twig->getTemplateClass('index');
        $twig->addTokenParser(new EnvironmentOptionsHashTokenParser(false));
        $classes[] = $twig->getTemplateClass('index');
        $twig->addNodeVisitor(new EnvironmentOptionsHashNodeVisitor());
        $classes[] = $twig->getTemplateClass('index');

        $this->assertSame($classes, array_unique($classes));
    }

    public function testEquivalentConfigurationIsDeterministicAcrossProcesses(): void
    {
        $first = $this->runFixtureProcess('environment_options_hash.php');
        $second = $this->runFixtureProcess('environment_options_hash.php');

        $this->assertSame($first, $second);
        $this->assertMatchesRegularExpression('/^__TwigTemplate_[a-f0-9]+$/', $first);
    }

    public function testComputingTheTemplateClassDoesNotRequireIniSet(): void
    {
        $this->assertSame('plain text', $this->runFixtureProcess('environment_options_hash_without_ini_set.php', ['-d', 'disable_functions=ini_set']));
    }

    private function createCacheDirectory(): string
    {
        $cache = sys_get_temp_dir().'/twig-environment-options-hash-'.bin2hex(random_bytes(6));
        mkdir($cache);

        return $cache;
    }

    private function createSandboxedEnvironment(ArrayLoader $loader, string $cache, array $filters = [], array $functions = [], string|bool $autoescape = false, array $tests = []): Environment
    {
        $policy = new SecurityPolicy([], $filters, [], [], $functions, $tests);
        $policy->setStrict(true);

        $twig = new Environment($loader, ['cache' => $cache, 'autoescape' => $autoescape]);
        $twig->addExtension(new SandboxExtension($policy, true));

        return $twig;
    }

    private function runFixtureProcess(string $fixture, array $phpOptions = []): string
    {
        $process = proc_open([\PHP_BINARY, ...$phpOptions, __DIR__.'/Fixtures/'.$fixture], [
            ['pipe', 'r'],
            ['pipe', 'w'],
            ['pipe', 'w'],
        ], $pipes);
        $this->assertIsResource($process);

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        $this->assertSame(0, proc_close($process), $stderr);

        return trim($stdout);
    }
}

final class EnvironmentOptionsHashCallables
{
    public static function htmlStrategy(string $name): string
    {
        return 'html';
    }

    public static function noAutoescapeStrategy(string $name): bool
    {
        return false;
    }

    public static function lower(string $value): string
    {
        return strtolower($value);
    }

    public static function upper(string $value): string
    {
        return strtoupper($value);
    }
}

final class EnvironmentOptionsHashConfigurableExtension extends AbstractExtension
{
    public function __construct(private \Closure $callable, private array $options = [])
    {
    }

    public function getFilters(): array
    {
        return [new TwigFilter('configurable', $this->callable, $this->options)];
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('configurable', $this->callable, $this->options)];
    }

    public function getTests(): array
    {
        return [new TwigTest('configurable', $this->callable)];
    }
}

final class EnvironmentOptionsHashConfigurableParserExtension extends AbstractExtension
{
    public function __construct(private array $tokenParsers = [], private array $nodeVisitors = [])
    {
    }

    public function getTokenParsers(): array
    {
        return $this->tokenParsers;
    }

    public function getNodeVisitors(): array
    {
        return $this->nodeVisitors;
    }
}

final class EnvironmentOptionsHashExtension extends AbstractExtension
{
    public function __construct(private bool $alwaysAllowed)
    {
    }

    public function getTokenParsers(): array
    {
        return [new EnvironmentOptionsHashTokenParser($this->alwaysAllowed)];
    }

    public function getFilters(): array
    {
        return [new TwigFilter('safe_filter', 'strtoupper', ['always_allowed_in_sandbox' => $this->alwaysAllowed])];
    }

    public function getTests(): array
    {
        return [new TwigTest('safe_test', static fn (int $value): bool => 0 === $value % 2, ['always_allowed_in_sandbox' => $this->alwaysAllowed])];
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('safe_function', static fn (): string => 'function', ['always_allowed_in_sandbox' => $this->alwaysAllowed])];
    }
}

final class EnvironmentOptionsHashLegacyCallableExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [new EnvironmentOptionsHashLegacyCallable('legacy_filter', 'filter')];
    }

    public function getFunctions(): array
    {
        return [new EnvironmentOptionsHashLegacyCallable('legacy_function', 'function')];
    }

    public function getTests(): array
    {
        return [new EnvironmentOptionsHashLegacyCallable('legacy_test', 'test')];
    }
}

final class EnvironmentOptionsHashLegacyCallable implements TwigCallableInterface
{
    public function __construct(private string $name, private string $type)
    {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getDynamicName(): string
    {
        return $this->name;
    }

    public function getCallable()
    {
        return null;
    }

    public function getNodeClass(): string
    {
        return Node::class;
    }

    public function needsCharset(): bool
    {
        return false;
    }

    public function needsEnvironment(): bool
    {
        return false;
    }

    public function needsContext(): bool
    {
        return false;
    }

    public function withDynamicArguments(string $name, string $dynamicName, array $arguments): TwigCallableInterface
    {
        return $this;
    }

    public function getArguments(): array
    {
        return [];
    }

    public function isVariadic(): bool
    {
        return false;
    }

    public function isDeprecated(): bool
    {
        return false;
    }

    public function getDeprecatingPackage(): string
    {
        return '';
    }

    public function getDeprecatedVersion(): string
    {
        return '';
    }

    public function getAlternative(): ?string
    {
        return null;
    }

    public function getMinimalNumberOfRequiredArguments(): int
    {
        return 0;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}

final class EnvironmentOptionsHashTokenParser extends AbstractTokenParser
{
    public function __construct(private bool $alwaysAllowed)
    {
    }

    public function parse(Token $token): Node
    {
        $this->parser->getStream()->expect(Token::BLOCK_END_TYPE);

        return new TextNode('tag', $token->getLine());
    }

    public function getTag(): string
    {
        return 'safe_tag';
    }

    public function isAlwaysAllowedInSandbox(): bool
    {
        return $this->alwaysAllowed;
    }
}

final class EnvironmentOptionsHashOtherTokenParser extends AbstractTokenParser
{
    public function parse(Token $token): Node
    {
        $this->parser->getStream()->expect(Token::BLOCK_END_TYPE);

        return new TextNode('other tag', $token->getLine());
    }

    public function getTag(): string
    {
        return 'safe_tag';
    }

    public function isAlwaysAllowedInSandbox(): bool
    {
        return true;
    }
}

final class EnvironmentOptionsHashStringable
{
    public function __toString(): string
    {
        return 'secret';
    }
}

final class EnvironmentOptionsHashUnusedDefault
{
    public function __construct()
    {
        throw new \RuntimeException('The unused parameter default must not be evaluated.');
    }
}

final class EnvironmentOptionsHashNodeVisitor implements NodeVisitorInterface
{
    public function enterNode(Node $node, Environment $env): Node
    {
        return $node;
    }

    public function leaveNode(Node $node, Environment $env): ?Node
    {
        return $node;
    }

    public function getPriority(): int
    {
        return 0;
    }
}

final class EnvironmentOptionsHashUppercaseNodeVisitor implements NodeVisitorInterface
{
    public function enterNode(Node $node, Environment $env): Node
    {
        return $node;
    }

    public function leaveNode(Node $node, Environment $env): ?Node
    {
        if ($node instanceof TextNode) {
            $node->setAttribute('data', strtoupper($node->getAttribute('data')));
        }

        return $node;
    }

    public function getPriority(): int
    {
        return 0;
    }
}
