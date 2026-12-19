<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Tests\Node\Expression\Binary;

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Node\Expression\Binary\NullCoalesceBinary;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Test\NodeTestCase;
use Twig\TwigFunction;

class NullCoalesceTest extends NodeTestCase
{
    public static function provideTests(): iterable
    {
        $left = new ContextVariable('foo', 1);
        $right = new ConstantExpression(2, 1);
        $node = new NullCoalesceBinary($left, $right, 1);

        return [[$node, "(((// line 1\narray_key_exists(\"foo\", \$context) &&  !(null === \$context[\"foo\"]))) ? (\$context[\"foo\"]) : (2))"]];
    }

    public function testAttributeValueIsReleasedAfterUse(): void
    {
        $item = new class {
            public ?\WeakReference $reference = null;

            public function getValue(): object
            {
                $value = new \stdClass();
                $this->reference = \WeakReference::create($value);

                return $value;
            }
        };

        $twig = new Environment(new ArrayLoader(['index' => '{% do item.value ?? false %}{{ is_released() ? "released" : "kept" }}']));
        $twig->addFunction(new TwigFunction('is_released', static fn (): bool => null === $item->reference->get()));

        $this->assertSame('released', $twig->render('index', ['item' => $item]));
    }
}
