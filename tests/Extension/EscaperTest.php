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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extension\EscaperExtension;
use Twig\Loader\ArrayLoader;
use Twig\Runtime\EscaperRuntime;

class EscaperTest extends TestCase
{
    #[DataProvider('provideNullCoalescingEscaperCases')]
    public function testNullCoalescingUsesTheValueItChecked(string $strategy, string $escapedValue, string $escapedFallback): void
    {
        $twig = new Environment(new ArrayLoader(['coalescing-'.$strategy => '{{ item.name ?? fallback }}']), ['autoescape' => $strategy, 'strict_variables' => true]);
        $twig->getRuntime(EscaperRuntime::class)->setEscaper('custom', static fn ($value) => '['.$value.']');
        $template = $twig->load('coalescing-'.$strategy);
        $item = new class {
            private ?string $name = '<name>';

            public function getName(): ?string
            {
                $name = $this->name;
                $this->name = null;

                return $name;
            }
        };

        $this->assertSame($escapedValue, $template->render(['item' => $item, 'fallback' => '<fallback>']));
        $this->assertSame($escapedFallback, $template->render(['item' => $item, 'fallback' => '<fallback>']));
        $this->assertSame($escapedFallback, $template->render(['fallback' => '<fallback>']));
    }

    public static function provideNullCoalescingEscaperCases(): iterable
    {
        yield 'HTML escaping' => ['html', '&lt;name&gt;', '&lt;fallback&gt;'];
        yield 'custom escaping' => ['custom', '[<name>]', '[<fallback>]'];
    }

    public function testLastModified(): void
    {
        $this->assertGreaterThan(1000000000, (new EscaperExtension())->getLastModified());
    }
}
