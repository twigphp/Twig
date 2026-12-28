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
use Twig\Util\BoundedCache;

class BoundedCacheTest extends TestCase
{
    public function testSetReturnsAndCachesTheValue(): void
    {
        $cache = null;

        $this->assertFalse(BoundedCache::set($cache, 'foo', false, 2, 3));
        $this->assertSame('value', BoundedCache::set($cache, 'bar', 'value', 2, 3));
        $this->assertSame(['foo' => false, 'bar' => 'value'], $cache);
    }

    public function testSetEmptiesTheCacheWhenFull(): void
    {
        $cache = ['foo' => 1, 'bar' => 2];

        $this->assertSame(3, BoundedCache::set($cache, 'baz', 3, 2, 3));
        $this->assertSame(['baz' => 3], $cache);
    }

    public function testSetDoesNotCacheLongKeys(): void
    {
        $cache = ['foo' => 1, 'bar' => 2];

        $this->assertSame(3, BoundedCache::set($cache, 'long', 3, 2, 3));
        $this->assertSame(['foo' => 1, 'bar' => 2], $cache);
    }
}
