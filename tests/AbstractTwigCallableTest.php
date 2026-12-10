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
use Twig\TwigFunction;

final class AbstractTwigCallableTest extends TestCase
{
    #[DataProvider('provideMismatchedDynamicArguments')]
    public function testMismatchedDynamicArgumentsThrow(string $pattern, array $arguments, int $expected): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(\sprintf('The dynamic argument count does not match the wildcard count for function "%s": expected %d, got %d.', $pattern, $expected, \count($arguments)));

        (new TwigFunction($pattern))->withDynamicArguments('greet_fr', $pattern, $arguments);
    }

    public static function provideMismatchedDynamicArguments(): iterable
    {
        yield 'fixed name with an argument' => ['greet_fr', ['fr'], 0];
        yield 'missing argument' => ['greet_*', [], 1];
        yield 'extra argument' => ['greet_*', ['fr', 'formal'], 1];
        yield 'missing second wildcard match' => ['*_*', ['greet'], 2];
    }

    public function testMatchingDynamicArguments(): void
    {
        $function = (new TwigFunction('*_*'))->withDynamicArguments('greet_fr', '*_*', ['greet', 'fr']);

        $this->assertSame('greet_fr', $function->getName());
        $this->assertSame('*_*', $function->getDynamicName());
        $this->assertSame(['greet', 'fr'], $function->getArguments());
    }
}
