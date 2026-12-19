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

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\PhpUnit\ExpectDeprecationTrait;
use Twig\Attribute\AsTwigFunction;
use Twig\Cache\CacheInterface;
use Twig\Cache\FilesystemCache;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use Twig\ExpressionParser\Infix\BinaryOperatorExpressionParser;
use Twig\ExpressionParser\InfixExpressionParserInterface;
use Twig\ExpressionParser\Prefix\UnaryOperatorExpressionParser;
use Twig\ExpressionParser\PrefixExpressionParserInterface;
use Twig\Extension\AbstractExtension;
use Twig\Extension\AttributeExtension;
use Twig\Extension\ExtensionInterface;
use Twig\Extension\GlobalsInterface;
use Twig\Loader\ArrayLoader;
use Twig\Loader\FilesystemLoader;
use Twig\Loader\LoaderInterface;
use Twig\Node\Node;
use Twig\NodeVisitor\NodeVisitorInterface;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\RuntimeLoader\RuntimeLoaderInterface;
use Twig\Source;
use Twig\Token;
use Twig\TokenParser\AbstractTokenParser;
use Twig\TokenParser\TokenParserInterface;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

class EnvironmentTest extends TestCase
{
    use ExpectDeprecationTrait;

    public function testVersionConstants(): void
    {
        $version = Environment::VERSION;
        $exploded = explode('-', $version);
        $this->assertEquals(Environment::EXTRA_VERSION, $exploded[1] ?? '');

        $version = $exploded[0];
        $exploded = explode('.', $version);
        $this->assertEquals(Environment::MAJOR_VERSION, $exploded[0]);
        $this->assertEquals(Environment::MINOR_VERSION, $exploded[1]);
        $this->assertEquals(Environment::RELEASE_VERSION, $exploded[2]);

        $this->assertEquals(Environment::VERSION_ID, Environment::MAJOR_VERSION * 10000 + Environment::MINOR_VERSION * 100 + Environment::RELEASE_VERSION);
    }

    public function testAutoescapeOption(): void
    {
        $loader = new ArrayLoader([
            'html' => '{{ foo }} {{ foo }}',
            'js' => '{{ bar }} {{ bar }}',
        ]);

        $twig = new Environment($loader, [
            'debug' => true,
            'cache' => false,
            'autoescape' => [$this, 'escapingStrategyCallback'],
        ]);

        $this->assertEquals('foo&lt;br/ &gt; foo&lt;br/ &gt;', $twig->render('html', ['foo' => 'foo<br/ >']));
        $this->assertEquals('foo\u003Cbr\/\u0020\u003E foo\u003Cbr\/\u0020\u003E', $twig->render('js', ['bar' => 'foo<br/ >']));
    }

    public function testRejectsTemplateWrapperFromAnotherEnvironment(): void
    {
        $foreign = new Environment(new ArrayLoader(['index' => 'foreign']));
        $twig = new Environment(new ArrayLoader());

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('can only be used with the "Twig\\Environment" that created it');

        $twig->load($foreign->load('index'));
    }

    /**
     * @group legacy
     */
    #[Group('legacy')]
    public function testResolveTemplateRejectsTemplateFromAnotherEnvironment(): void
    {
        $foreign = new Environment(new ArrayLoader(['index' => 'foreign']));
        $twig = new Environment(new ArrayLoader());

        $this->expectDeprecation('Since twig/twig 3.9: Passing a "Twig\Template" instance to "Twig\Environment::resolveTemplate" is deprecated.');
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('A "Twig\Template" can only be used with the "Twig\Environment" that created it.');

        $twig->resolveTemplate([$foreign->load('index')->unwrap($foreign)]);
    }

    /**
     * @group legacy
     */
    #[Group('legacy')]
    public function testCloningIsDeprecated(): void
    {
        $this->expectDeprecation('Since twig/twig 3.30: Cloning a "Twig\Environment" instance is deprecated and will throw in Twig 4.0; build a new environment instead.');

        $twig = new Environment(new ArrayLoader());

        $this->assertInstanceOf(Environment::class, clone $twig);
    }

    public function escapingStrategyCallback($name)
    {
        return $name;
    }

    public function testGlobals(): void
    {
        $loader = $this->createMock(LoaderInterface::class);
        $loader->expects($this->any())->method('getSourceContext')->willReturn(new Source('', ''));

        // globals can be added after calling getGlobals
        $twig = new Environment($loader);
        $twig->addGlobal('foo', 'foo');
        $twig->getGlobals();
        $twig->addGlobal('foo', 'bar');
        $globals = $twig->getGlobals();
        $this->assertEquals('bar', $globals['foo']);

        // globals can be modified after a template has been loaded
        $twig = new Environment($loader);
        $twig->addGlobal('foo', 'foo');
        $twig->getGlobals();
        $twig->load('index');
        $twig->addGlobal('foo', 'bar');
        $globals = $twig->getGlobals();
        $this->assertEquals('bar', $globals['foo']);

        // globals can be modified after extensions init
        $twig = new Environment($loader);
        $twig->addGlobal('foo', 'foo');
        $twig->getGlobals();
        $twig->getFunctions();
        $twig->addGlobal('foo', 'bar');
        $globals = $twig->getGlobals();
        $this->assertEquals('bar', $globals['foo']);

        // globals can be modified after extensions and a template has been loaded
        $arrayLoader = new ArrayLoader(['index' => '{{foo}}']);
        $twig = new Environment($arrayLoader);
        $twig->addGlobal('foo', 'foo');
        $twig->getGlobals();
        $twig->getFunctions();
        $twig->load('index');
        $twig->addGlobal('foo', 'bar');
        $globals = $twig->getGlobals();
        $this->assertEquals('bar', $globals['foo']);

        $twig = new Environment($arrayLoader);
        $twig->getGlobals();
        $twig->addGlobal('foo', 'bar');
        $template = $twig->load('index');
        $this->assertEquals('bar', $template->render([]));

        // globals cannot be added after a template has been loaded
        $twig = new Environment($loader);
        $twig->addGlobal('foo', 'foo');
        $twig->getGlobals();
        $twig->load('index');
        try {
            $twig->addGlobal('bar', 'bar');
            $this->fail();
        } catch (\LogicException $e) {
            $this->assertArrayNotHasKey('bar', $twig->getGlobals());
        }

        // globals cannot be added after extensions init
        $twig = new Environment($loader);
        $twig->addGlobal('foo', 'foo');
        $twig->getGlobals();
        $twig->getFunctions();
        try {
            $twig->addGlobal('bar', 'bar');
            $this->fail();
        } catch (\LogicException $e) {
            $this->assertArrayNotHasKey('bar', $twig->getGlobals());
        }

        // globals cannot be added after extensions and a template has been loaded
        $twig = new Environment($loader);
        $twig->addGlobal('foo', 'foo');
        $twig->getGlobals();
        $twig->getFunctions();
        $twig->load('index');
        try {
            $twig->addGlobal('bar', 'bar');
            $this->fail();
        } catch (\LogicException $e) {
            $this->assertArrayNotHasKey('bar', $twig->getGlobals());
        }

        // test adding globals after a template has been loaded without call to getGlobals
        $twig = new Environment($loader);
        $twig->load('index');
        try {
            $twig->addGlobal('bar', 'bar');
            $this->fail();
        } catch (\LogicException $e) {
            $this->assertArrayNotHasKey('bar', $twig->getGlobals());
        }
    }

    /**
     * @group legacy
     */
    #[Group('legacy')]
    public function testReindexingIntegerKeysInEnvironmentGlobalsIsDeprecated(): void
    {
        $twig = new Environment(new ArrayLoader(['globals' => '{{ _context[0] }} {{ _context["042"] }}']));

        $this->expectDeprecation('Since twig/twig 3.32: Using the integer name "42" for a global is deprecated as Twig might reindex it; Twig 4.0 will preserve it. Use a non-integer name instead.');
        $twig->addGlobal('42', 'reindexed');
        $twig->addGlobal('042', 'unchanged');

        $this->assertSame('reindexed unchanged', $twig->render('globals'));
    }

    /**
     * @group legacy
     */
    #[Group('legacy')]
    public function testReindexingIntegerKeysInExtensionGlobalsIsDeprecated(): void
    {
        $twig = new Environment(new ArrayLoader(['globals' => '{{ _context[0] }}']));
        $twig->addExtension(new class extends AbstractExtension implements GlobalsInterface {
            public function getGlobals(): array
            {
                return [-42 => 'reindexed'];
            }
        });

        $this->expectDeprecation('Since twig/twig 3.32: Using the integer name "-42" for a global in extension "Twig\Extension\AbstractExtension@anonymous" is deprecated as Twig might reindex it; Twig 4.0 will preserve it. Use a non-integer name instead.');

        $this->assertSame('reindexed', $twig->render('globals'));
    }

    public function testExtensionsAreNotInitializedWhenRenderingACompiledTemplate(): void
    {
        $cache = new FilesystemCache($dir = sys_get_temp_dir().'/twig');
        $options = ['cache' => $cache, 'auto_reload' => false, 'debug' => false];

        // force compilation
        $twig = new Environment($loader = new ArrayLoader(['index' => '{{ foo }}']), $options);
        $twig->addExtension($extension = new class extends AbstractExtension {
            public bool $throw = false;

            public function getFilters(): array
            {
                if ($this->throw) {
                    throw new \RuntimeException('Extension are not supposed to be initialized.');
                }

                return parent::getFilters();
            }
        });

        $key = $cache->generateKey('index', $twig->getTemplateClass('index'));
        $cache->write($key, $twig->compileSource(new Source('{{ foo }}', 'index')));

        // check that extensions won't be initialized when rendering a template that is already in the cache
        $twig = new Environment($loader, $options);
        $extension->throw = true;
        $twig->addExtension($extension);

        // render template
        $output = $twig->render('index', ['foo' => 'bar']);
        $this->assertEquals('bar', $output);

        FilesystemHelper::removeDir($dir);
    }

    public function testAutoReloadCacheMiss(): void
    {
        $templateName = __FUNCTION__;
        $templateContent = __FUNCTION__;

        $cache = $this->createMock(CacheInterface::class);
        $loader = $this->getMockLoader($templateName, $templateContent);
        $twig = new Environment($loader, ['cache' => $cache, 'auto_reload' => true, 'debug' => false]);

        // Cache miss: getTimestamp returns 0 and as a result the load() is
        // skipped.
        $cache->expects($this->once())
            ->method('generateKey')
            ->willReturn('key');
        $cache->expects($this->once())
            ->method('getTimestamp')
            ->willReturn(0);
        $loader->expects($this->never())
            ->method('isFresh');
        $cache->expects($this->once())
            ->method('write');
        $cache->expects($this->once())
            ->method('load');

        $twig->load($templateName);
    }

    public function testAutoReloadCacheHit(): void
    {
        $templateName = __FUNCTION__;
        $templateContent = __FUNCTION__;

        $cache = $this->createMock(CacheInterface::class);
        $loader = $this->getMockLoader($templateName, $templateContent);
        $twig = new Environment($loader, ['cache' => $cache, 'auto_reload' => true, 'debug' => false]);

        $now = time();

        // Cache hit: getTimestamp returns something > extension timestamps and
        // the loader returns true for isFresh().
        $cache->expects($this->once())
            ->method('generateKey')
            ->willReturn('key');
        $cache->expects($this->once())
            ->method('getTimestamp')
            ->willReturn($now);
        $loader->expects($this->once())
            ->method('isFresh')
            ->willReturn(true);
        $cache->expects($this->atLeastOnce())
            ->method('load');

        $twig->load($templateName);
    }

    public function testAutoReloadOutdatedCacheHit(): void
    {
        $templateName = __FUNCTION__;
        $templateContent = __FUNCTION__;

        $cache = $this->createMock(CacheInterface::class);
        $loader = $this->getMockLoader($templateName, $templateContent);
        $twig = new Environment($loader, ['cache' => $cache, 'auto_reload' => true, 'debug' => false]);

        $now = time();

        $cache->expects($this->once())
            ->method('generateKey')
            ->willReturn('key');
        $cache->expects($this->once())
            ->method('getTimestamp')
            ->willReturn($now);
        $loader->expects($this->once())
            ->method('isFresh')
            ->willReturn(false);
        $cache->expects($this->once())
            ->method('write');
        $cache->expects($this->once())
            ->method('load');

        $twig->load($templateName);
    }

    public function testHasGetExtensionByClassName(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension($ext = new EnvironmentTest_Extension());
        $this->assertSame($ext, $twig->getExtension(EnvironmentTest_Extension::class));
        $this->assertSame($ext, $twig->getExtension(EnvironmentTest_Extension::class));
    }

    public function testAddExtension(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension(new EnvironmentTest_Extension());

        $this->assertArrayHasKey('test', $twig->getTokenParsers());
        $this->assertArrayHasKey('foo_filter', $twig->getFilters());
        $this->assertArrayHasKey('foo_function', $twig->getFunctions());
        $this->assertArrayHasKey('foo_test', $twig->getTests());
        $this->assertNotNull($twig->getExpressionParsers()->getByName(PrefixExpressionParserInterface::class, 'foo_unary'));
        $this->assertNotNull($twig->getExpressionParsers()->getByName(InfixExpressionParserInterface::class, 'foo_binary'));
        $this->assertArrayHasKey('foo_global', $twig->getGlobals());
        $visitors = $twig->getNodeVisitors();
        $found = false;
        foreach ($visitors as $visitor) {
            if ($visitor instanceof EnvironmentTest_NodeVisitor) {
                $found = true;
            }
        }
        $this->assertTrue($found);
    }

    public function testAddMockExtension(): void
    {
        $extension = $this->createMock(ExtensionInterface::class);
        $loader = new ArrayLoader(['page' => 'hey']);

        $twig = new Environment($loader);
        $twig->addExtension($extension);

        $this->assertInstanceOf(ExtensionInterface::class, $twig->getExtension($extension::class));
        $this->assertTrue($twig->isTemplateFresh('page', time()));
    }

    public function testOverrideExtension(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension(new EnvironmentTest_Extension());

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Unable to register extension "Twig\Tests\EnvironmentTest_Extension" as it is already registered.');

        $twig->addExtension(new EnvironmentTest_Extension());
    }

    public function testAddRuntimeLoader(): void
    {
        $runtimeLoader = $this->createMock(RuntimeLoaderInterface::class);
        $runtimeLoader->expects($this->any())->method('load')->willReturn(new EnvironmentTest_Runtime());

        $loader = new ArrayLoader([
            'func_array' => '{{ from_runtime_array("foo") }}',
            'func_array_default' => '{{ from_runtime_array() }}',
            'func_array_named_args' => '{{ from_runtime_array(name="foo") }}',
            'func_string' => '{{ from_runtime_string("foo") }}',
            'func_string_default' => '{{ from_runtime_string() }}',
            'func_string_named_args' => '{{ from_runtime_string(name="foo") }}',
        ]);

        $twig = new Environment($loader, ['autoescape' => false]);
        $twig->addExtension(new EnvironmentTest_ExtensionWithoutRuntime());
        $twig->addRuntimeLoader($runtimeLoader);

        $this->assertEquals('foo', $twig->render('func_array'));
        $this->assertEquals('bar', $twig->render('func_array_default'));
        $this->assertEquals('foo', $twig->render('func_array_named_args'));
        $this->assertEquals('foo', $twig->render('func_string'));
        $this->assertEquals('bar', $twig->render('func_string_default'));
        $this->assertEquals('foo', $twig->render('func_string_named_args'));
    }

    public function testGetExtensionReturnsTheRuntimeOfAnExtensionRegisteredWithAttributes(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => '{{ attribute_function("foo") }}']));
        $twig->addExtension(new AttributeExtension(EnvironmentTest_ExtensionWithAttributes::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            EnvironmentTest_ExtensionWithAttributes::class => static fn (): EnvironmentTest_ExtensionWithAttributes => new EnvironmentTest_ExtensionWithAttributes('bar'),
        ]));

        $extension = $twig->getExtension(EnvironmentTest_ExtensionWithAttributes::class);

        $this->assertInstanceOf(EnvironmentTest_ExtensionWithAttributes::class, $extension);
        $this->assertSame($twig->getRuntime(EnvironmentTest_ExtensionWithAttributes::class), $extension);
        $this->assertSame('foobar', $twig->render('index'));
    }

    public function testGetExtensionReturnsTheAttributeExtensionOfAClassThatIsNotAnExtension(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension($extension = new AttributeExtension(EnvironmentTest_Runtime::class));

        $this->assertSame($extension, $twig->getExtension(EnvironmentTest_Runtime::class));
    }

    public function testGetRuntimeFallsBackToTheRegisteredExtension(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => '{{ attribute_function("foo") }}']));
        $twig->addExtension($extension = new EnvironmentTest_ExtensionWithAttributes('bar'));

        $this->assertSame($extension, $twig->getRuntime(EnvironmentTest_ExtensionWithAttributes::class));
        $this->assertSame('foobar', $twig->render('index'));
    }

    public function testGetExtensionReturnsTheExtensionRegisteredWithItsOwnClass(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension($extension = new EnvironmentTest_ExtensionWithAttributes('bar'));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            EnvironmentTest_ExtensionWithAttributes::class => static fn (): EnvironmentTest_ExtensionWithAttributes => new EnvironmentTest_ExtensionWithAttributes('runtime'),
        ]));

        $this->assertSame($extension, $twig->getExtension(EnvironmentTest_ExtensionWithAttributes::class));
        $this->assertNotSame($extension, $twig->getRuntime(EnvironmentTest_ExtensionWithAttributes::class));
    }

    public function testFailLoadTemplate(): void
    {
        $template = 'testFailLoadTemplate.twig';
        $twig = new Environment(new ArrayLoader([$template => false]));

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('Failed to load Twig template "testFailLoadTemplate.twig", index "112233": cache might be corrupted in "testFailLoadTemplate.twig".');

        $twig->loadTemplate($twig->getTemplateClass($template), $template, 112233);
    }

    public function testUndefinedFunctionCallback(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->registerUndefinedFunctionCallback(static function (string $name): TwigFunction|false {
            if ('dynamic' === $name) {
                return new TwigFunction('dynamic', static function (): string { return 'dynamic'; });
            }

            return false;
        });

        $this->assertNull($twig->getFunction('does_not_exist'));
        $this->assertInstanceOf(TwigFunction::class, $function = $twig->getFunction('dynamic'));
        $this->assertSame('dynamic', $function->getName());
    }

    public function testUndefinedFilterCallback(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->registerUndefinedFilterCallback(static function (string $name): TwigFilter|false {
            if ('dynamic' === $name) {
                return new TwigFilter('dynamic', static function (): string { return 'dynamic'; });
            }

            return false;
        });

        $this->assertNull($twig->getFilter('does_not_exist'));
        $this->assertInstanceOf(TwigFilter::class, $filter = $twig->getFilter('dynamic'));
        $this->assertSame('dynamic', $filter->getName());
    }

    public function testUndefinedTestCallback(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->registerUndefinedTestCallback(static function (string $name): TwigTest|false {
            if ('dynamic' === $name) {
                return new TwigTest('dynamic', static function (): string { return 'dynamic'; });
            }

            return false;
        });

        $this->assertNull($twig->getTest('does_not_exist'));
        $this->assertInstanceOf(TwigTest::class, $test = $twig->getTest('dynamic'));
        $this->assertSame('dynamic', $test->getName());
    }

    public function testUndefinedTokenParserCallback(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->registerUndefinedTokenParserCallback(function (string $name) {
            if ('dynamic' === $name) {
                $parser = $this->createMock(TokenParserInterface::class);
                $parser->expects($this->once())->method('getTag')->willReturn('dynamic');

                return $parser;
            }

            return false;
        });

        $this->assertNull($twig->getTokenParser('does_not_exist'));
        $this->assertInstanceOf(TokenParserInterface::class, $parser = $twig->getTokenParser('dynamic'));
        $this->assertSame('dynamic', $parser->getTag());
    }

    /**
     * @group legacy
     */
    #[Group('legacy')]
    public function testLegacyEchoingNode(): void
    {
        $loader = new ArrayLoader(['echo_bar' => 'A{% set v %}B{% test %}C{% endset %}D{% test %}E{{ v }}F{% set w %}{% test %}{% endset %}G{{ w }}H']);

        $twig = new Environment($loader);
        $twig->addExtension(new EnvironmentTest_Extension());

        if ($twig->useYield()) {
            $this->expectException(SyntaxError::class);
            $this->expectExceptionMessage('An exception has been thrown during the compilation of a template ("You cannot enable the "use_yield" option of Twig as node "Twig\Tests\EnvironmentTest_LegacyEchoingNode" is not marked as ready for it; please make it ready and then flag it with the #[\Twig\Attribute\YieldReady] attribute.") in "echo_bar".');
        } else {
            $this->expectDeprecation(<<<'EOF'
Since twig/twig 3.9: Twig node "Twig\Tests\EnvironmentTest_LegacyEchoingNode" is not marked as ready for using "yield" instead of "echo"; please make it ready and then flag it with the #[\Twig\Attribute\YieldReady] attribute.
  Since twig/twig 3.9: Using "echo" is deprecated, use "yield" instead in "Twig\Tests\EnvironmentTest_LegacyEchoingNode", then flag the class with #[\Twig\Attribute\YieldReady].
EOF
            );
        }

        $this->assertSame('ADbarEBbarCFGbarH', $twig->render('echo_bar'));
    }

    protected function getMockLoader($templateName, $templateContent)
    {
        $loader = $this->createMock(LoaderInterface::class);
        $loader->expects($this->any())
          ->method('getSourceContext')
          ->with($templateName)
          ->willReturn(new Source($templateContent, $templateName));
        $loader->expects($this->any())
          ->method('getCacheKey')
          ->with($templateName)
          ->willReturn($templateName);

        return $loader;
    }

    public function testResettingGlobals(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => '']));
        $twig->addExtension(new class extends AbstractExtension implements GlobalsInterface {
            public function getGlobals(): array
            {
                return [
                    'global_ext' => bin2hex(random_bytes(16)),
                ];
            }
        });

        // Force extensions initialization
        $twig->load('index');

        // Simulate request
        $g1 = $twig->getGlobals();
        // Simulate another call from request 1 (the globals are cached)
        $g2 = $twig->getGlobals();
        $this->assertSame($g1['global_ext'], $g2['global_ext']);

        // Simulate request 2
        $twig->resetGlobals();
        $g3 = $twig->getGlobals();
        $this->assertNotSame($g3['global_ext'], $g2['global_ext']);
    }

    public function testHotCache(): void
    {
        $dir = sys_get_temp_dir().'/twig-hot-cache-test';
        if (is_dir($dir)) {
            FilesystemHelper::removeDir($dir);
        }
        mkdir($dir);
        file_put_contents($dir.'/index.twig', 'x');
        try {
            $twig = new Environment(new FilesystemLoader($dir), [
                'debug' => false,
                'auto_reload' => false,
                'cache' => $dir.'/cache',
            ]);

            // prime the cache
            $this->assertSame('x', $twig->load('index.twig')->render([]));

            // update the template
            file_put_contents($dir.'/index.twig', 'y');

            // re-render, should use the cached version
            $this->assertSame('x', $twig->load('index.twig')->render([]));

            // clear the cache
            $twig->removeCache('index.twig');

            // re-render, should use the updated template
            $this->assertSame('y', $twig->load('index.twig')->render([]));

            // the new template should not be cached
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir.'/cache', \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            $count = 0;
            foreach ($iterator as $fileInfo) {
                if (!$fileInfo->isDir()) {
                    ++$count;
                }
            }
            $this->assertSame(0, $count);

            // re-render, should use the updated template
            $this->assertSame('y', $twig->load('index.twig')->render([]));
        } finally {
            FilesystemHelper::removeDir($dir);
        }
    }

    public function testLoadReusesTheWrapperOfAnAlreadyLoadedTemplate(): void
    {
        $twig = new Environment(new ArrayLoader(['index.twig' => 'x']));

        $this->assertSame($twig->load('index.twig'), $twig->load('index.twig'));
    }

    public function testRepeatedlyRemovingACacheDoesNotAccumulateWrappers(): void
    {
        $dir = sys_get_temp_dir().'/twig-wrapper-growth-test';
        if (is_dir($dir)) {
            FilesystemHelper::removeDir($dir);
        }
        mkdir($dir.'/cache', 0777, true);
        file_put_contents($dir.'/index.twig', 'x');

        try {
            $twig = new Environment(new FilesystemLoader($dir), ['cache' => $dir.'/cache', 'auto_reload' => false]);
            for ($i = 0; $i < 10; ++$i) {
                $twig->load('index.twig');
                $twig->removeCache('index.twig');
            }
            $twig->load('index.twig');

            $wrappers = (new \ReflectionObject($twig))->getProperty('loadedWrappers')->getValue($twig);
            $this->assertCount(1, $wrappers);
        } finally {
            FilesystemHelper::removeDir($dir);
        }
    }

    public function testLoadFollowsALoaderThatResolvesANameDifferently(): void
    {
        $dir = sys_get_temp_dir().'/twig-loader-change-test';
        if (is_dir($dir)) {
            FilesystemHelper::removeDir($dir);
        }
        mkdir($dir.'/a', 0777, true);
        mkdir($dir.'/b', 0777, true);
        file_put_contents($dir.'/a/index.twig', 'a');
        file_put_contents($dir.'/b/index.twig', 'b');

        try {
            $loader = new FilesystemLoader([$dir.'/a']);
            $twig = new Environment($loader, ['cache' => false]);

            $this->assertSame('a', $twig->load('index.twig')->render([]));

            // the loader now resolves the same name to another file
            $loader->prependPath($dir.'/b');

            $this->assertSame('b', $twig->load('index.twig')->render([]));
        } finally {
            FilesystemHelper::removeDir($dir);
        }
    }

    public function testTemplateClassFollowsExtensionsAddedAfterItWasComputed(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => '']));
        $cls = $twig->getTemplateClass('index');

        $twig->addExtension(new EnvironmentTest_Extension_WithGlobals());
        $this->assertNotSame($cls, $cls = $twig->getTemplateClass('index'));

        $twig->setExtensions([new EnvironmentTest_ExtensionWithoutRuntime()]);
        $this->assertNotSame($cls, $cls = $twig->getTemplateClass('index'));

        $other = new Environment(new ArrayLoader(['index' => '']));
        $other->setExtensions([new EnvironmentTest_Extension_WithGlobals(), new EnvironmentTest_ExtensionWithoutRuntime()]);
        $this->assertSame($cls, $other->getTemplateClass('index'));
    }

    public function testTemplateCacheDistinguishesAnExtensionFromItsAttributeWrapper(): void
    {
        $dir = sys_get_temp_dir().'/twig-extension-cache-'.bin2hex(random_bytes(8));
        $loader = new ArrayLoader(['index' => '{{ cache_test_function() }}']);
        $options = ['cache' => $dir, 'auto_reload' => false];

        try {
            $eager = new Environment($loader, $options);
            $eager->addExtension(new EnvironmentTest_CacheTestExtension());
            $this->assertSame('ok', $eager->render('index'));

            $lazy = new Environment($loader, $options);
            $lazy->addExtension(new AttributeExtension(EnvironmentTest_CacheTestExtension::class));
            $lazy->addRuntimeLoader(new FactoryRuntimeLoader([
                EnvironmentTest_CacheTestExtension::class => static fn (): EnvironmentTest_CacheTestExtension => new EnvironmentTest_CacheTestExtension(),
            ]));

            $this->assertSame('ok', $lazy->render('index'));
            $this->assertNotSame($eager->getTemplateClass('index'), $lazy->getTemplateClass('index'));
        } finally {
            FilesystemHelper::removeDir($dir);
        }
    }

    public function testTemplateClassFollowsDebugAndStrictVariablesChanges(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => '']));
        $cls = $twig->getTemplateClass('index');

        $twig->enableDebug();
        $debugCls = $twig->getTemplateClass('index');
        $this->assertNotSame($cls, $debugCls);
        $this->assertSame((new Environment(new ArrayLoader(['index' => '']), ['debug' => true]))->getTemplateClass('index'), $debugCls);

        $twig->disableDebug();
        $this->assertSame($cls, $twig->getTemplateClass('index'));

        $twig->enableStrictVariables();
        $strictCls = $twig->getTemplateClass('index');
        $this->assertNotSame($cls, $strictCls);
        $this->assertSame((new Environment(new ArrayLoader(['index' => '']), ['strict_variables' => true]))->getTemplateClass('index'), $strictCls);

        $twig->disableStrictVariables();
        $this->assertSame($cls, $twig->getTemplateClass('index'));
    }

    public function testCompiledTemplatesDoNotDependOnTheLocationOfTheirSource(): void
    {
        $dir = sys_get_temp_dir().'/twig-relocation-test';
        if (is_dir($dir)) {
            FilesystemHelper::removeDir($dir);
        }
        foreach (['a', 'b'] as $project) {
            mkdir($dir.'/'.$project.'/templates', 0777, true);
            file_put_contents($dir.'/'.$project.'/templates/relocated.twig', '{% embed "relocated_layout.twig" %}{% block content %}{{ foo }}{% endblock %}{% endembed %}');
            file_put_contents($dir.'/'.$project.'/templates/relocated_layout.twig', '{% block content %}{% endblock %}');
        }

        try {
            $a = new Environment(new FilesystemLoader('templates', $dir.'/a'), ['strict_variables' => true]);
            $b = new Environment(new FilesystemLoader('templates', $dir.'/b'), ['strict_variables' => true]);

            $this->assertSame($a->getTemplateClass('relocated.twig'), $b->getTemplateClass('relocated.twig'));
            $this->assertSame($a->compileSource($a->getLoader()->getSourceContext('relocated.twig')), $b->compileSource($b->getLoader()->getSourceContext('relocated.twig')));

            foreach (['a' => $a, 'b' => $b] as $project => $twig) {
                $path = realpath($dir.'/'.$project.'/templates/relocated.twig');
                $this->assertSame($path, $twig->load('relocated.twig')->getSourceContext()->getPath());

                try {
                    $twig->render('relocated.twig');
                    $this->fail();
                } catch (RuntimeError $e) {
                    $this->assertSame('Variable "foo" does not exist in "relocated.twig" at line 1.', $e->getMessage());
                    $this->assertSame($path, $e->getFile());
                    $this->assertSame(1, $e->getLine());
                }
            }
        } finally {
            FilesystemHelper::removeDir($dir);
        }
    }

    public function testCompiledTemplatesOnlyAskTheLoaderForTheirPathWhenNeeded(): void
    {
        $dir = sys_get_temp_dir().'/twig-lazy-path-test';
        if (is_dir($dir)) {
            FilesystemHelper::removeDir($dir);
        }
        mkdir($dir);
        file_put_contents($dir.'/lazy_path.twig', '{{ foo }}');

        try {
            $loader = new class(new FilesystemLoader($dir)) implements LoaderInterface {
                public int $reads = 0;

                public function __construct(
                    private LoaderInterface $loader,
                ) {
                }

                public function getSourceContext(string $name): Source
                {
                    ++$this->reads;

                    return $this->loader->getSourceContext($name);
                }

                public function getCacheKey(string $name): string
                {
                    return $this->loader->getCacheKey($name);
                }

                public function isFresh(string $name, int $time): bool
                {
                    return $this->loader->isFresh($name, $time);
                }

                public function exists(string $name): bool
                {
                    return $this->loader->exists($name);
                }
            };
            $twig = new Environment($loader, ['strict_variables' => true]);

            $this->assertSame('bar', $twig->render('lazy_path.twig', ['foo' => 'bar']));
            $loader->reads = 0;

            $twig = new Environment($loader, ['strict_variables' => true]);
            $template = $twig->load('lazy_path.twig');
            $this->assertSame('bar', $template->render(['foo' => 'bar']));
            $this->assertSame(0, $loader->reads);

            for ($i = 0; $i < 2; ++$i) {
                try {
                    $template->render([]);
                    $this->fail();
                } catch (RuntimeError $e) {
                    $this->assertSame(realpath($dir.'/lazy_path.twig'), $e->getFile());
                }
            }
            $this->assertSame(realpath($dir.'/lazy_path.twig'), $template->getSourceContext()->getPath());
            $this->assertSame(1, $loader->reads);
        } finally {
            FilesystemHelper::removeDir($dir);
        }
    }

    public function testDebugTemplatesInstantiatedWithoutTheirConstructorKnowTheirPath(): void
    {
        $twig = new Environment(new FilesystemLoader(__DIR__.'/Fixtures/errors'), ['debug' => true]);
        $twig->load('base.html');

        $template = (new \ReflectionClass($twig->getTemplateClass('base.html')))->newInstanceWithoutConstructor();

        $this->assertSame('base.html', $template->getSourceContext()->getName());
        $this->assertSame(realpath(__DIR__.'/Fixtures/errors/base.html'), $template->getSourceContext()->getPath());
    }

    public function testCompiledTemplatesResolveTheirPathWithTheLoaderTheyWereLoadedWith(): void
    {
        $dir = sys_get_temp_dir().'/twig-loader-swap-test';
        if (is_dir($dir)) {
            FilesystemHelper::removeDir($dir);
        }
        mkdir($dir);
        file_put_contents($dir.'/loader_swap.twig', '{{ foo }}');

        try {
            $twig = new Environment(new FilesystemLoader($dir), ['strict_variables' => true]);
            $template = $twig->load('loader_swap.twig');
            $twig->setLoader(new ArrayLoader());

            try {
                $template->render([]);
                $this->fail();
            } catch (RuntimeError $e) {
                $this->assertSame(realpath($dir.'/loader_swap.twig'), $e->getFile());
            }
        } finally {
            FilesystemHelper::removeDir($dir);
        }
    }

    public function testCompiledTemplatesKeepTheirErrorWhenTheLoaderFailsToResolveTheirPath(): void
    {
        $loader = new class implements LoaderInterface {
            public bool $down = false;

            public function getSourceContext(string $name): Source
            {
                if ($this->down) {
                    throw new \RuntimeException('The storage is down.');
                }

                return new Source('{{ foo }}', $name, '/path/to/'.$name);
            }

            public function getCacheKey(string $name): string
            {
                return $name;
            }

            public function isFresh(string $name, int $time): bool
            {
                return true;
            }

            public function exists(string $name): bool
            {
                return true;
            }
        };
        $twig = new Environment($loader, ['strict_variables' => true]);
        $template = $twig->load('failing_loader.twig');
        $loader->down = true;

        try {
            $template->render([]);
            $this->fail();
        } catch (RuntimeError $e) {
            $this->assertSame('Variable "foo" does not exist in "failing_loader.twig" at line 1.', $e->getMessage());
            $this->assertSame('', $e->getSourceContext()->getPath());
        }
    }

    public function testTheSourceOfACompiledTemplateCanBeSerialized(): void
    {
        $twig = new Environment(new FilesystemLoader(__DIR__.'/Fixtures/errors'));
        $source = unserialize(serialize($twig->load('base.html')->getSourceContext()));

        $this->assertSame('base.html', $source->getName());
        $this->assertSame(realpath(__DIR__.'/Fixtures/errors/base.html'), $source->getPath());
    }

    public function testStringTemplatesHaveNoPath(): void
    {
        $twig = new Environment(new ArrayLoader(), ['strict_variables' => true]);
        $template = $twig->createTemplate('{{ foo }}');

        try {
            $template->render([]);
            $this->fail();
        } catch (RuntimeError $e) {
            $this->assertSame('', $e->getSourceContext()->getPath());
        }
    }

    public function testTemplatesInstantiatedWithoutTheirConstructorDoNotFailOnTheirPath(): void
    {
        $twig = new Environment(new FilesystemLoader(__DIR__.'/Fixtures/errors'));
        $twig->load('base.html');

        $template = (new \ReflectionClass($twig->getTemplateClass('base.html')))->newInstanceWithoutConstructor();

        $this->assertSame('base.html', $template->getSourceContext()->getName());
        $this->assertSame('', $template->getSourceContext()->getPath());
    }

    public function testTemplateClassDependsOnOptimizations(): void
    {
        $loader = new ArrayLoader(['index' => '']);

        $this->assertNotSame(
            (new Environment($loader))->getTemplateClass('index'),
            (new Environment($loader, ['optimizations' => 0]))->getTemplateClass('index'),
        );
    }
}

class EnvironmentTest_Extension_WithGlobals extends AbstractExtension
{
    public function getGlobals()
    {
        return [
            'foo_global' => 'foo_global',
        ];
    }
}

class EnvironmentTest_Extension extends AbstractExtension implements GlobalsInterface
{
    public function getTokenParsers(): array
    {
        return [
            new EnvironmentTest_TokenParser(),
        ];
    }

    public function getNodeVisitors(): array
    {
        return [
            new EnvironmentTest_NodeVisitor(),
        ];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('foo_filter'),
        ];
    }

    public function getTests(): array
    {
        return [
            new TwigTest('foo_test'),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('foo_function'),
        ];
    }

    public function getExpressionParsers(): array
    {
        return [
            new UnaryOperatorExpressionParser('', 'foo_unary', 0),
            new BinaryOperatorExpressionParser('', 'foo_binary', 0),
        ];
    }

    public function getGlobals(): array
    {
        return [
            'foo_global' => 'foo_global',
        ];
    }
}

class EnvironmentTest_TokenParser extends AbstractTokenParser
{
    public function parse(Token $token): Node
    {
        $this->parser->getStream()->expect(Token::BLOCK_END_TYPE);

        return new EnvironmentTest_LegacyEchoingNode([], [], 1);
    }

    public function getTag(): string
    {
        return 'test';
    }
}

class EnvironmentTest_NodeVisitor implements NodeVisitorInterface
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

class EnvironmentTest_ExtensionWithoutRuntime extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('from_runtime_array', ['Twig\Tests\EnvironmentTest_Runtime', 'fromRuntime']),
            new TwigFunction('from_runtime_string', 'Twig\Tests\EnvironmentTest_Runtime::fromRuntime'),
        ];
    }
}

class EnvironmentTest_Runtime
{
    public function fromRuntime($name = 'bar')
    {
        return $name;
    }
}

class EnvironmentTest_LegacyEchoingNode extends Node
{
    public function compile($compiler): void
    {
        $compiler
            ->addDebugInfo($this)
            ->write('echo "bar";')
        ;
    }
}

class EnvironmentTest_ExtensionWithAttributes extends AttributeExtension
{
    public function __construct(
        private string $suffix,
    ) {
    }

    #[AsTwigFunction('attribute_function')]
    public function attributeFunction(string $value): string
    {
        return $value.$this->suffix;
    }
}

class EnvironmentTest_CacheTestExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        // Bind the callable to this extension instance. Delegating to AttributeExtension would resolve it through the runtime.
        return [new TwigFunction('cache_test_function', $this->cacheTestFunction(...))];
    }

    #[AsTwigFunction('cache_test_function')]
    public function cacheTestFunction(): string
    {
        return 'ok';
    }
}
