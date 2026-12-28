<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Util;

/**
 * Limits the memory used by arrays that cache values by name.
 *
 * It only covers writes, so that reading a cached value does not need a method call.
 *
 * @author Fabien Potencier <fabien@symfony.com>
 *
 * @internal
 */
final class BoundedCache
{
    /**
     * Caches a value, unless its key is too long, and empties the cache first when it is full.
     *
     * @template T
     *
     * @param array<T>|null $cache
     * @param T             $value
     *
     * @return T
     */
    public static function set(?array &$cache, string $key, mixed $value, int $maxEntries, int $maxKeyLength): mixed
    {
        if (\strlen($key) > $maxKeyLength) {
            return $value;
        }

        if (null === $cache || \count($cache) >= $maxEntries) {
            $cache = [];
        }

        return $cache[$key] = $value;
    }
}
