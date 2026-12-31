<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Cache;

/**
 * Implements a cache on the filesystem.
 *
 * @author Andrew Tch <andrew@noop.lv>
 */
class FilesystemCache implements CacheInterface, RemovableCacheInterface
{
    public const FORCE_BYTECODE_INVALIDATION = 1;

    private $directory;
    private $options;
    private bool $checkOpcache;

    public function __construct(string $directory, int $options = 0)
    {
        $this->directory = rtrim($directory, '\/').'/';
        $this->options = $options;
        // OPcache can still hold a compiled file removed from disk, which FORCE_BYTECODE_INVALIDATION wants compiled again.
        // Its API also warns on each call when restricted, and it checks the file anyway when it validates timestamps on each call.
        $this->checkOpcache = !($options & self::FORCE_BYTECODE_INVALIDATION)
            && \function_exists('opcache_is_script_cached')
            && !\ini_get('opcache.restrict_api')
            && (!filter_var(\ini_get('opcache.validate_timestamps'), \FILTER_VALIDATE_BOOLEAN) || \ini_get('opcache.revalidate_freq'));
    }

    public function generateKey(string $name, string $className): string
    {
        $hash = hash(\PHP_VERSION_ID < 80100 ? 'sha256' : 'xxh128', $className);

        return $this->directory.$hash[0].$hash[1].'/'.$hash.'.php';
    }

    public function load(string $key): void
    {
        if (($this->checkOpcache && opcache_is_script_cached($key)) || is_file($key)) {
            @include_once $key;
        }
    }

    public function write(string $key, string $content): void
    {
        $dir = \dirname($key);
        if (!is_dir($dir)) {
            if (false === @mkdir($dir, 0777, true)) {
                clearstatcache(true, $dir);
                if (!is_dir($dir)) {
                    throw new \RuntimeException(\sprintf('Unable to create the cache directory (%s).', $dir));
                }
            }
        } elseif (!is_writable($dir)) {
            throw new \RuntimeException(\sprintf('Unable to write in the cache directory (%s).', $dir));
        }

        $tmpFile = tempnam($dir, basename($key));
        if (false !== @file_put_contents($tmpFile, $content) && $this->rename($tmpFile, $key)) {
            @chmod($key, 0666 & ~umask());

            if (self::FORCE_BYTECODE_INVALIDATION == ($this->options & self::FORCE_BYTECODE_INVALIDATION)) {
                // Compile cached file into bytecode cache
                if (\function_exists('opcache_invalidate') && filter_var(\ini_get('opcache.enable'), \FILTER_VALIDATE_BOOLEAN)) {
                    @opcache_invalidate($key, true);
                } elseif (\function_exists('apc_compile_file')) {
                    apc_compile_file($key);
                }
            }

            return;
        }

        throw new \RuntimeException(\sprintf('Failed to write cache file "%s".', $key));
    }

    public function remove(string $name, string $cls): void
    {
        $key = $this->generateKey($name, $cls);
        if (!@unlink($key) && file_exists($key)) {
            throw new \RuntimeException(\sprintf('Failed to delete cache file "%s".', $key));
        }
    }

    public function getTimestamp(string $key): int
    {
        if (!is_file($key)) {
            return 0;
        }

        return (int) @filemtime($key);
    }

    private function rename(string $tmpFile, string $key): bool
    {
        $renamed = @rename($tmpFile, $key);

        // Windows refuses to replace a file while another process has it open: retry for at least 1s
        for ($i = 0; !$renamed && '\\' === \DIRECTORY_SEPARATOR && $i < 100; ++$i) {
            usleep(10000);
            $renamed = @rename($tmpFile, $key);
        }

        return $renamed;
    }
}
