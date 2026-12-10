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
use Twig\TwigFunction;

final class AbstractTwigCallableTest extends TestCase
{
    use ExpectDeprecationTrait;

    /**
     * @group legacy
     *
     * @dataProvider provideMismatchedDynamicArguments
     */
    #[Group('legacy'), DataProvider('provideMismatchedDynamicArguments')]
    public function testMismatchedDynamicArgumentsAreDeprecated(string $pattern, array $arguments, int $expected): void
    {
        $this->expectDeprecation(\sprintf('Since twig/twig 3.32: Passing a dynamic argument count that does not match the wildcard count for function "%s" is deprecated: expected %d, got %d.', $pattern, $expected, \count($arguments)));

        $function = (new TwigFunction($pattern))->withDynamicArguments('greet_fr', $pattern, $arguments);

        $this->assertSame($arguments, $function->getArguments());
    }

    public static function provideMismatchedDynamicArguments(): iterable
    {
        yield 'fixed name with an argument' => ['greet_fr', ['fr'], 0];
        yield 'missing argument' => ['greet_*', [], 1];
        yield 'extra argument' => ['greet_*', ['fr', 'formal'], 1];
        yield 'missing second wildcard match' => ['*_*', ['greet'], 2];
    }
}
