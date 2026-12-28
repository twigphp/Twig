<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Tests\Loader;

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
use Twig\Error\LoaderError;
use Twig\Loader\FilesystemLoader;

class FilesystemTest extends TestCase
{
    public function testGetSourceContext(): void
    {
        $path = __DIR__.'/../Fixtures';
        $loader = new FilesystemLoader([$path]);
        $this->assertEquals('errors/index.html', $loader->getSourceContext('errors/index.html')->getName());
        $this->assertEquals(realpath($path.'/errors/index.html'), realpath($loader->getSourceContext('errors/index.html')->getPath()));
    }

    /**
     * @dataProvider getNamesToNormalize
     */
    #[DataProvider('getNamesToNormalize')]
    public function testGetSourceContextNormalizesName(string $expected, string $name): void
    {
        $loader = new FilesystemLoader([__DIR__.'/../Fixtures']);
        $loader->addPath(__DIR__.'/../Fixtures', 'foo');

        $this->assertSame($expected, $loader->getSourceContext($name)->getName());
    }

    public static function getNamesToNormalize(): iterable
    {
        yield ['errors/index.html', 'errors\index.html'];
        yield ['errors/index.html', 'errors//index.html'];
        yield ['errors/index.html', '/errors/index.html'];
        yield ['errors/index.html', './errors/index.html'];
        yield ['errors/index.html', 'errors/./index.html'];
        yield ['errors/index.html', 'filters/../errors/index.html'];
        yield ['errors/index.html', 'filters/./..//errors/index.html'];
        yield ['errors/index.html', '@__main__/errors/index.html'];
        yield ['errors/index.html', '@__main__/./errors/index.html'];
        yield ['@foo/errors/index.html', '@foo/errors/index.html'];
        yield ['@foo/errors/index.html', '@foo//errors/index.html'];
        yield ['@foo/errors/index.html', '@foo/./errors/index.html'];
        yield ['@foo/errors/index.html', '@foo/filters/../errors/index.html'];
    }

    public function testNormalizingANameKeepsItsNamespace(): void
    {
        $loader = new FilesystemLoader([__DIR__.'/Fixtures/normal']);
        $loader->addPath(__DIR__.'/Fixtures/named', 'named');

        $this->assertTrue($loader->exists('@named/index.html'));
        $this->assertFalse($loader->exists('/@named/index.html'));
        $this->assertFalse($loader->exists('./@named/index.html'));
        $this->assertFalse($loader->exists('@__main__/@named/index.html'));
    }

    /**
     * @dataProvider getNamesInErrorMessages
     */
    #[DataProvider('getNamesInErrorMessages')]
    public function testErrorMessagesUseTheNameAsPassed(string $expected, string $name): void
    {
        $loader = new FilesystemLoader([__DIR__.'/../Fixtures']);

        try {
            $loader->getSourceContext($name);
            $this->fail();
        } catch (LoaderError $e) {
            $this->assertStringContainsString($expected, $e->getMessage());
        }
    }

    public static function getNamesInErrorMessages(): iterable
    {
        yield ['Unable to find template "errors\\missing.html"', 'errors\\missing.html'];
        yield ['Unable to find template "/errors/missing.html"', '/errors/missing.html'];
        yield ['Unable to find template "./errors/missing.html"', './errors/missing.html'];
        yield ['Unable to find template "@__main__/errors/missing.html"', '@__main__/errors/missing.html'];
        yield ['outside configured directories (errors/../../../etc/passwd)', 'errors/../../../etc/passwd'];
    }

    public function testErrorMessagesDoNotDependOnTheSpellingThatFailedFirst(): void
    {
        $loader = new FilesystemLoader([__DIR__.'/../Fixtures']);
        try {
            $loader->getSourceContext('errors\\missing.html');
            $this->fail();
        } catch (LoaderError $e) {
        }

        $this->expectException(LoaderError::class);
        $this->expectExceptionMessage('Unable to find template "errors/missing.html"');

        $loader->getSourceContext('errors/missing.html');
    }

    /**
     * @dataProvider getSecurityTests
     */
    #[DataProvider('getSecurityTests')]
    public function testSecurity($template): void
    {
        $loader = new FilesystemLoader([__DIR__.'/../Fixtures']);
        $loader->addPath(__DIR__.'/../Fixtures', 'foo');

        try {
            $loader->getCacheKey($template);
            $this->fail();
        } catch (LoaderError $e) {
            $this->assertStringNotContainsString('Unable to find template', $e->getMessage());
        }
    }

    public static function getSecurityTests()
    {
        return [
            ["AutoloaderTest\0.php"],
            ['..\\AutoloaderTest.php'],
            ['..\\\\\\AutoloaderTest.php'],
            ['../AutoloaderTest.php'],
            ['..////AutoloaderTest.php'],
            ['./../AutoloaderTest.php'],
            ['.\\..\\AutoloaderTest.php'],
            ['././././././../AutoloaderTest.php'],
            ['.\\./.\\./.\\./../AutoloaderTest.php'],
            ['foo/../../AutoloaderTest.php'],
            ['foo\\..\\..\\AutoloaderTest.php'],
            ['foo/../bar/../../AutoloaderTest.php'],
            ['foo/bar/../../../AutoloaderTest.php'],
            ['filters/../../AutoloaderTest.php'],
            ['filters//..//..//AutoloaderTest.php'],
            ['filters\\..\\..\\AutoloaderTest.php'],
            ['filters\\\\..\\\\..\\\\AutoloaderTest.php'],
            ['filters\\//../\\/\\..\\AutoloaderTest.php'],
            ['/../AutoloaderTest.php'],
            ['@__main__/../AutoloaderTest.php'],
            ['@foo/../AutoloaderTest.php'],
            ['@__main__/../../AutoloaderTest.php'],
            ['@foo/../../AutoloaderTest.php'],
        ];
    }

    /**
     * @dataProvider getBasePaths
     */
    #[DataProvider('getBasePaths')]
    public function testPaths($basePath, $cacheKey, $rootPath): void
    {
        $loader = new FilesystemLoader([$basePath.'/normal', $basePath.'/normal_bis'], $rootPath);
        $loader->setPaths([$basePath.'/named', $basePath.'/named_bis'], 'named');
        $loader->addPath($basePath.'/named_ter', 'named');
        $loader->addPath($basePath.'/normal_ter');
        $loader->prependPath($basePath.'/normal_final');
        $loader->prependPath($basePath.'/named/../named_quater', 'named');
        $loader->prependPath($basePath.'/named_final', 'named');

        $this->assertEquals([
            $basePath.'/normal_final',
            $basePath.'/normal',
            $basePath.'/normal_bis',
            $basePath.'/normal_ter',
        ], $loader->getPaths());
        $this->assertEquals([
            $basePath.'/named_final',
            $basePath.'/named/../named_quater',
            $basePath.'/named',
            $basePath.'/named_bis',
            $basePath.'/named_ter',
        ], $loader->getPaths('named'));

        // do not use realpath here as it would make the test unuseful
        $this->assertEquals($cacheKey, str_replace('\\', '/', $loader->getCacheKey('@named/named_absolute.html')));
        $this->assertEquals("path (final)\n", $loader->getSourceContext('index.html')->getCode());
        $this->assertEquals("path (final)\n", $loader->getSourceContext('@__main__/index.html')->getCode());
        $this->assertEquals("named path (final)\n", $loader->getSourceContext('@named/index.html')->getCode());
    }

    public function testGetCacheKeyFollowsPathsPrependedAfterItWasComputed(): void
    {
        $basePath = __DIR__.'/Fixtures';
        $loader = new FilesystemLoader([$basePath.'/normal'], $basePath);

        $this->assertSame('normal/index.html', str_replace('\\', '/', $loader->getCacheKey('index.html')));

        $loader->prependPath($basePath.'/normal_final');

        $this->assertSame('normal_final/index.html', str_replace('\\', '/', $loader->getCacheKey('index.html')));
    }

    public function testGetCacheKeyStopsCachingNewNamesWhenFull(): void
    {
        $limit = 10000;
        $loader = $this->getMockBuilder(FilesystemLoader::class)->onlyMethods(['findTemplate'])->getMock();
        $loader->expects($this->exactly($limit + 2))->method('findTemplate')->willReturnArgument(0);

        for ($i = 0; $i < $limit; ++$i) {
            $loader->getCacheKey('template-'.$i.'.html');
        }

        $this->assertSame('uncached.html', $loader->getCacheKey('uncached.html'));
        $this->assertSame('uncached.html', $loader->getCacheKey('uncached.html'));
        $this->assertSame('template-0.html', $loader->getCacheKey('template-0.html'));

        $lastCachedName = 'template-'.($limit - 1).'.html';
        $this->assertSame($lastCachedName, $loader->getCacheKey($lastCachedName));
    }

    public function testGetCacheKeyDoesNotCacheLongNames(): void
    {
        $loader = $this->getMockBuilder(FilesystemLoader::class)->onlyMethods(['findTemplate'])->getMock();
        $loader->expects($this->exactly(3))->method('findTemplate')->willReturnArgument(0);

        foreach ([str_repeat('a', 1024), str_repeat('a', 1025)] as $name) {
            $this->assertSame($name, $loader->getCacheKey($name));
            $this->assertSame($name, $loader->getCacheKey($name));
        }
    }

    public function testErrorCacheIsEmptiedWhenFull(): void
    {
        $loader = $this->createLoaderWithErrorCache();

        for ($i = 0; $i < 10000; ++$i) {
            $this->assertFalse($loader->exists('missing-'.$i.'.html'));
        }
        $this->assertCount(10000, $loader->getErrorCache());

        $this->assertFalse($loader->exists('missing-10000.html'));
        $this->assertSame(['missing-10000.html'], array_keys($loader->getErrorCache()));

        $messages = [
            'missing-0.html' => 'Unable to find template "missing-0.html"',
            'missing-10000.html' => 'Unable to find template "missing-10000.html"',
            '@missing/index.html' => 'There are no registered paths for namespace "missing".',
        ];
        foreach ($messages as $name => $message) {
            try {
                $loader->getSourceContext($name);
                $this->fail('A LoaderError should be thrown.');
            } catch (LoaderError $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }

        $this->assertSame(['missing-10000.html', 'missing-0.html', '@missing/index.html'], array_keys($loader->getErrorCache()));
        $this->assertTrue($loader->exists('index.html'));
    }

    public function testErrorsOfLongNamesAreNotCached(): void
    {
        $loader = $this->createLoaderWithErrorCache();

        foreach ([str_repeat('a', 1024), str_repeat('a', 1025), '@'.str_repeat('a', 1024).'/index.html'] as $name) {
            $this->assertFalse($loader->exists($name));
        }

        $this->assertSame([str_repeat('a', 1024)], array_keys($loader->getErrorCache()));
    }

    private function createLoaderWithErrorCache(): FilesystemLoader
    {
        return new class([__DIR__.'/Fixtures/normal']) extends FilesystemLoader {
            public function getErrorCache(): array
            {
                return $this->errorCache;
            }
        };
    }

    public static function getBasePaths()
    {
        return [
            [
                __DIR__.'/Fixtures',
                'tests/Loader/Fixtures/named_quater/named_absolute.html',
                null,
            ],
            [
                __DIR__.'/Fixtures/../Fixtures',
                'tests/Loader/Fixtures/named_quater/named_absolute.html',
                null,
            ],
            [
                'tests/Loader/Fixtures',
                'tests/Loader/Fixtures/named_quater/named_absolute.html',
                getcwd(),
            ],
            [
                'Fixtures',
                'Fixtures/named_quater/named_absolute.html',
                getcwd().'/tests/Loader',
            ],
            [
                'Fixtures',
                'Fixtures/named_quater/named_absolute.html',
                getcwd().'/tests/../tests/Loader',
            ],
        ];
    }

    public function testEmptyConstructor(): void
    {
        $loader = new FilesystemLoader();
        $this->assertEquals([], $loader->getPaths());
    }

    public function testGetNamespaces(): void
    {
        $loader = new FilesystemLoader(sys_get_temp_dir());
        $this->assertEquals([FilesystemLoader::MAIN_NAMESPACE], $loader->getNamespaces());

        $loader->addPath(sys_get_temp_dir(), 'named');
        $this->assertEquals([FilesystemLoader::MAIN_NAMESPACE, 'named'], $loader->getNamespaces());
    }

    /**
     * @dataProvider getPathsThatAreNotDirectories
     */
    #[DataProvider('getPathsThatAreNotDirectories')]
    public function testAddingAPathThatIsNotADirectoryThrows(string $method, string $path, array $extraArgs): void
    {
        $loader = new FilesystemLoader([], __DIR__);

        try {
            $loader->$method($path, 'named', ...$extraArgs);
            $this->fail('A LoaderError should have been thrown.');
        } catch (LoaderError $e) {
            $this->assertSame(\sprintf('The "%s" directory does not exist ("%s").', $path, realpath(__DIR__).\DIRECTORY_SEPARATOR.$path), $e->getMessage());
        }

        $this->assertSame([], $loader->getPaths('named'));
    }

    public static function getPathsThatAreNotDirectories(): iterable
    {
        foreach (['addPath', 'prependPath'] as $method) {
            foreach (['Fixtures/missing', 'Fixtures/normal/index.html'] as $path) {
                yield [$method, $path, []];
                yield [$method, $path, [true]];
            }
        }
    }

    /**
     * @dataProvider getPathMethods
     */
    #[DataProvider('getPathMethods')]
    public function testAddingAPathWithoutCheckingItAcceptsAMissingDirectory(string $method): void
    {
        $loader = new FilesystemLoader([], __DIR__);
        $loader->addPath('Fixtures/named', 'named', false);
        $loader->$method('Fixtures/missing/', 'named', false);

        $expected = 'addPath' === $method ? ['Fixtures/named', 'Fixtures/missing'] : ['Fixtures/missing', 'Fixtures/named'];
        $this->assertSame($expected, $loader->getPaths('named'));
        $this->assertSame("named path\n", $loader->getSourceContext('@named/index.html')->getCode());

        $this->expectException(LoaderError::class);
        $this->expectExceptionMessage(\sprintf('Unable to find template "@named/nowhere.html" (looked into: %s).', implode(', ', $expected)));

        $loader->getSourceContext('@named/nowhere.html');
    }

    /**
     * @dataProvider getPathMethods
     */
    #[DataProvider('getPathMethods')]
    public function testAddingAPathWithoutCheckingItInvalidatesTheCache(string $method): void
    {
        $loader = new FilesystemLoader([], __DIR__);
        $loader->addPath('Fixtures/normal', 'named');
        $this->assertFalse($loader->exists('@named/named_absolute.html'));

        $loader->$method('Fixtures/named_quater', 'named', false);

        $this->assertSame("named path (quater)\n", $loader->getSourceContext('@named/named_absolute.html')->getCode());
    }

    public static function getPathMethods(): iterable
    {
        yield ['addPath'];
        yield ['prependPath'];
    }

    public function testFindTemplateExceptionNamespace(): void
    {
        $basePath = __DIR__.'/Fixtures';

        $loader = new FilesystemLoader([$basePath.'/normal']);
        $loader->addPath($basePath.'/named', 'named');

        try {
            $loader->getSourceContext('@named/nowhere.html');
        } catch (\Exception $e) {
            $this->assertInstanceOf(LoaderError::class, $e);
            $this->assertStringContainsString('Unable to find template "@named/nowhere.html"', $e->getMessage());
        }
    }

    public function testFindTemplateWithCache(): void
    {
        $basePath = __DIR__.'/Fixtures';

        $loader = new FilesystemLoader([$basePath.'/normal']);
        $loader->addPath($basePath.'/named', 'named');

        // prime the cache for index.html in the named namespace
        $namedSource = $loader->getSourceContext('@named/index.html')->getCode();
        $this->assertEquals("named path\n", $namedSource);

        // get index.html from the main namespace
        $this->assertEquals("path\n", $loader->getSourceContext('index.html')->getCode());
    }

    public function testLoadTemplateAndRenderBlockWithCache(): void
    {
        $loader = new FilesystemLoader([]);
        $loader->addPath(__DIR__.'/Fixtures/themes/theme2');
        $loader->addPath(__DIR__.'/Fixtures/themes/theme1');
        $loader->addPath(__DIR__.'/Fixtures/themes/theme1', 'default_theme');

        $twig = new Environment($loader);

        $template = $twig->load('blocks.html.twig');
        $this->assertSame('block from theme 1', $template->renderBlock('b1', []));

        $template = $twig->load('blocks.html.twig');
        $this->assertSame('block from theme 2', $template->renderBlock('b2', []));
    }

    public static function getArrayInheritanceTests()
    {
        return [
            'valid array inheritance' => ['array_inheritance_valid_parent.html.twig'],
            'array inheritance with empty first template' => ['array_inheritance_empty_parent.html.twig'],
            'array inheritance with non-existent first template' => ['array_inheritance_nonexistent_parent.html.twig'],
        ];
    }

    /**
     * @dataProvider getArrayInheritanceTests
     */
    #[DataProvider('getArrayInheritanceTests')]
    public function testArrayInheritance(string $templateName): void
    {
        $loader = new FilesystemLoader([]);
        $loader->addPath(__DIR__.'/Fixtures/inheritance');

        $twig = new Environment($loader);

        $template = $twig->load($templateName);
        $this->assertSame('VALID Child', $template->renderBlock('body', []));
    }

    public function testLoadTemplateFromPhar(): void
    {
        $loader = new FilesystemLoader([]);
        // phar-sample.phar was created with the following script:
        // $f = new Phar('phar-test.phar');
        // $f->addFromString('hello.twig', 'hello from phar');
        $loader->addPath('phar://'.__DIR__.'/Fixtures/phar/phar-sample.phar');
        $this->assertSame('hello from phar', $loader->getSourceContext('hello.twig')->getCode());
    }

    public function testTemplateExistsAlwaysReturnsBool(): void
    {
        $loader = new FilesystemLoader([]);
        $this->assertFalse($loader->exists("foo\0.twig"));
        $this->assertFalse($loader->exists('../foo.twig'));
        $this->assertFalse($loader->exists('@foo'));
        $this->assertFalse($loader->exists('foo'));
        $this->assertFalse($loader->exists('@foo/bar.twig'));

        $loader->addPath(__DIR__.'/Fixtures/normal');
        $this->assertTrue($loader->exists('index.html'));
        $loader->addPath(__DIR__.'/Fixtures/normal', 'foo');
        $this->assertTrue($loader->exists('@foo/index.html'));
    }
}
