<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Loader;

use Twig\Error\LoaderError;
use Twig\Source;

/**
 * Loads template from the filesystem.
 *
 * @author Fabien Potencier <fabien@symfony.com>
 */
class FilesystemLoader implements LoaderInterface
{
    /** Identifier of the main namespace. */
    public const MAIN_NAMESPACE = '__main__';

    private const MAX_CACHED_KEYS = 10000;
    private const MAX_CACHED_NAME_LENGTH = 1024;

    /**
     * @var array<string, list<string>>
     */
    protected $paths = [];
    protected $cache = [];
    protected $errorCache = [];

    /**
     * @var array<string, string>
     */
    private $cacheKeyCache = [];

    private $rootPath;

    /**
     * @param string|string[] $paths    A path or an array of paths where to look for templates
     * @param string|null     $rootPath The root path common to all relative paths (null for getcwd())
     */
    public function __construct($paths = [], ?string $rootPath = null)
    {
        $this->rootPath = ($rootPath ?? getcwd()).\DIRECTORY_SEPARATOR;
        if (null !== $rootPath && false !== ($realPath = realpath($rootPath))) {
            $this->rootPath = $realPath.\DIRECTORY_SEPARATOR;
        }

        if ($paths) {
            $this->setPaths($paths);
        }
    }

    /**
     * Returns the paths to the templates.
     *
     * @return list<string>
     */
    public function getPaths(string $namespace = self::MAIN_NAMESPACE): array
    {
        return $this->paths[$namespace] ?? [];
    }

    /**
     * Returns the path namespaces.
     *
     * The main namespace is always defined.
     *
     * @return list<string>
     */
    public function getNamespaces(): array
    {
        return array_keys($this->paths);
    }

    /**
     * @param string|string[] $paths A path or an array of paths where to look for templates
     */
    public function setPaths($paths, string $namespace = self::MAIN_NAMESPACE): void
    {
        if (!\is_array($paths)) {
            $paths = [$paths];
        }

        $this->paths[$namespace] = [];
        foreach ($paths as $path) {
            $this->addPath($path, $namespace);
        }
    }

    /**
     * @param bool $check Whether to check that the directory exists; pass false when the caller already checked it
     *
     * @throws LoaderError
     */
    public function addPath(string $path, string $namespace = self::MAIN_NAMESPACE/* , bool $check = true */): void
    {
        // invalidate the cache
        $this->cache = $this->errorCache = $this->cacheKeyCache = [];

        if (\func_num_args() < 3 || func_get_arg(2)) {
            $checkPath = $this->isAbsolutePath($path) ? $path : $this->rootPath.$path;
            if (!is_dir($checkPath)) {
                throw new LoaderError(\sprintf('The "%s" directory does not exist ("%s").', $path, $checkPath));
            }
        }

        $this->paths[$namespace][] = rtrim($path, '/\\');
    }

    /**
     * @param bool $check Whether to check that the directory exists; pass false when the caller already checked it
     *
     * @throws LoaderError
     */
    public function prependPath(string $path, string $namespace = self::MAIN_NAMESPACE/* , bool $check = true */): void
    {
        // invalidate the cache
        $this->cache = $this->errorCache = $this->cacheKeyCache = [];

        if (\func_num_args() < 3 || func_get_arg(2)) {
            $checkPath = $this->isAbsolutePath($path) ? $path : $this->rootPath.$path;
            if (!is_dir($checkPath)) {
                throw new LoaderError(\sprintf('The "%s" directory does not exist ("%s").', $path, $checkPath));
            }
        }

        $path = rtrim($path, '/\\');

        if (!isset($this->paths[$namespace])) {
            $this->paths[$namespace][] = $path;
        } else {
            array_unshift($this->paths[$namespace], $path);
        }
    }

    public function getSourceContext(string $name): Source
    {
        if (null === $path = $this->findTemplate($name)) {
            return new Source('', $name, '');
        }

        return new Source(file_get_contents($path), $this->normalizeName($name), $path);
    }

    public function getCacheKey(string $name): string
    {
        if (isset($this->cacheKeyCache[$name])) {
            return $this->cacheKeyCache[$name];
        }

        if (null === $path = $this->findTemplate($name)) {
            return '';
        }
        $len = \strlen($this->rootPath);
        if (0 === strncmp($this->rootPath, $path, $len)) {
            $path = substr($path, $len);
        }

        if (\count($this->cacheKeyCache) < self::MAX_CACHED_KEYS && \strlen($name) <= self::MAX_CACHED_NAME_LENGTH) {
            $this->cacheKeyCache[$name] = $path;
        }

        return $path;
    }

    /**
     * @return bool
     */
    public function exists(string $name)
    {
        $name = $this->normalizeName($name);

        if (isset($this->cache[$name])) {
            return true;
        }

        return null !== $this->findTemplate($name, false);
    }

    public function isFresh(string $name, int $time): bool
    {
        // false support to be removed in 3.0
        if (null === $path = $this->findTemplate($name)) {
            return false;
        }

        return filemtime($path) < $time;
    }

    /**
     * @return string|null
     */
    protected function findTemplate(string $name, bool $throw = true)
    {
        $originalName = $name;
        $name = $this->normalizeName($name);

        if (isset($this->cache[$name])) {
            return $this->cache[$name];
        }

        if (isset($this->errorCache[$originalName])) {
            if (!$throw) {
                return null;
            }

            throw new LoaderError($this->errorCache[$originalName]);
        }

        try {
            [$namespace, $shortname] = $this->parseName($name);

            $this->validateName($shortname, $originalName);
        } catch (LoaderError $e) {
            if (!$throw) {
                return null;
            }

            throw $e;
        }

        if (!isset($this->paths[$namespace])) {
            return $this->handleNotFound($originalName, \sprintf('There are no registered paths for namespace "%s".', $namespace), $throw);
        }

        foreach ($this->paths[$namespace] as $path) {
            if (!$this->isAbsolutePath($path)) {
                $path = $this->rootPath.$path;
            }

            if (is_file($path.'/'.$shortname)) {
                if (false !== $realpath = realpath($path.'/'.$shortname)) {
                    return $this->cache[$name] = $realpath;
                }

                return $this->cache[$name] = $path.'/'.$shortname;
            }
        }

        return $this->handleNotFound($originalName, \sprintf('Unable to find template "%s" (looked into: %s).', $originalName, implode(', ', $this->paths[$namespace])), $throw);
    }

    /**
     * @return null
     */
    private function handleNotFound(string $name, string $error, bool $throw)
    {
        if (\strlen($name) <= self::MAX_CACHED_NAME_LENGTH) {
            if (\count($this->errorCache) >= self::MAX_CACHED_KEYS) {
                $this->errorCache = [];
            }

            $this->errorCache[$name] = $error;
        }

        if ($throw) {
            throw new LoaderError($error);
        }

        return null;
    }

    private function normalizeName(string $name): string
    {
        $name = str_replace('\\', '/', $name);

        if (!preg_match('#(?:^|/)[/.]|^@'.self::MAIN_NAMESPACE.'/#', $name)) {
            return $name;
        }

        $prefix = '';
        if ('@' === $name[0] && false !== $pos = strpos($name, '/')) {
            $prefix = substr($name, 0, $pos + 1);
            $name = substr($name, $pos + 1);
        }

        $parts = [];
        foreach (explode('/', $name) as $part) {
            if ('..' === $part && $parts && '..' !== end($parts)) {
                array_pop($parts);
            } elseif ('' !== $part && '.' !== $part) {
                $parts[] = $part;
            }
        }
        $name = implode('/', $parts);

        if ('' === $prefix || '@'.self::MAIN_NAMESPACE.'/' === $prefix) {
            // without the main namespace, a name starting with "@" would be read as a namespaced name
            return str_starts_with($name, '@') ? '@'.self::MAIN_NAMESPACE.'/'.$name : $name;
        }

        return $prefix.$name;
    }

    private function parseName(string $name, string $default = self::MAIN_NAMESPACE): array
    {
        if (isset($name[0]) && '@' == $name[0]) {
            if (false === $pos = strpos($name, '/')) {
                throw new LoaderError(\sprintf('Malformed namespaced template name "%s" (expecting "@namespace/template_name").', $name));
            }

            $namespace = substr($name, 1, $pos - 1);
            $shortname = substr($name, $pos + 1);

            return [$namespace, $shortname];
        }

        return [$default, $name];
    }

    private function validateName(string $name, string $originalName): void
    {
        if (str_contains($name, "\0")) {
            throw new LoaderError('A template name cannot contain NUL bytes.');
        }

        $name = ltrim($name, '/');
        $parts = explode('/', $name);
        $level = 0;
        foreach ($parts as $part) {
            if ('..' === $part) {
                --$level;
            } elseif ('.' !== $part) {
                ++$level;
            }

            if ($level < 0) {
                throw new LoaderError(\sprintf('Looks like you try to load a template outside configured directories (%s).', $originalName));
            }
        }
    }

    private function isAbsolutePath(string $file): bool
    {
        return strspn($file, '/\\', 0, 1)
            || (\strlen($file) > 3 && ctype_alpha($file[0])
                && ':' === $file[1]
                && strspn($file, '/\\', 2, 1)
            )
            || null !== parse_url($file, \PHP_URL_SCHEME)
        ;
    }
}
