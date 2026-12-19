<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Extra\Clock\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Extension\CoreExtension;
use Twig\Extra\Clock\ClockExtension;
use Twig\Loader\ArrayLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

class ClockExtensionTest extends TestCase
{
    public function testNowReturnsTheTimeOfTheClock(): void
    {
        $clock = new FrozenClock(new \DateTimeImmutable('2026-03-14 10:15:30.123456 UTC'));
        $twig = $this->createEnvironment($clock, 'UTC');

        $this->assertSame('2026-03-14T10:15:30.123456+00:00', $twig->getExtension(ClockExtension::class)->now($twig)->format('Y-m-d\TH:i:s.uP'));
        $this->assertSame('2026-03-14 10:15:30', $twig->createTemplate('{{ now()|date("Y-m-d H:i:s") }}')->render());

        $clock->now = $clock->now->modify('+90 seconds');

        $this->assertSame('2026-03-14 10:17:00', $twig->createTemplate('{{ now()|date("Y-m-d H:i:s") }}')->render());
    }

    public function testTodayReturnsMidnightOfTheClock(): void
    {
        $twig = $this->createEnvironment(new FrozenClock(new \DateTimeImmutable('2026-03-14 10:15:30.123456 UTC')), 'UTC');

        $this->assertSame('2026-03-14T00:00:00.000000+00:00', $twig->getExtension(ClockExtension::class)->today($twig)->format('Y-m-d\TH:i:s.uP'));
        $this->assertSame('2026-03-14 00:00:00', $twig->createTemplate('{{ today()|date("Y-m-d H:i:s") }}')->render());
    }

    #[DataProvider('provideDaysWithAMidnightTransition')]
    public function testTodayReturnsTheStartOfTheLocalDay(string $time, string $expected, string $timezone = 'America/Havana'): void
    {
        $twig = $this->createEnvironment(new FrozenClock(new \DateTimeImmutable($time)), $timezone);

        $this->assertSame($expected, $twig->createTemplate('{{ today()|date("c") }}')->render());
    }

    public static function provideDaysWithAMidnightTransition(): iterable
    {
        yield 'first midnight' => ['2024-11-03 04:45 UTC', '2024-11-03T00:00:00-04:00'];
        yield 'second midnight' => ['2024-11-03 05:45 UTC', '2024-11-03T00:00:00-04:00'];
        yield 'noon after a repeated midnight' => ['2024-11-03 17:00 UTC', '2024-11-03T00:00:00-04:00'];
        yield 'skipped midnight' => ['2024-03-10 17:00 UTC', '2024-03-10T01:00:00-04:00'];
        yield 'repeated midnight outside of DST' => ['2010-03-04 14:00 UTC', '2010-03-05T00:00:00+11:00', 'Antarctica/Casey'];
    }

    public function testTodaySupportsFixedOffsetTimezones(): void
    {
        $twig = $this->createEnvironment(new FrozenClock(new \DateTimeImmutable('2026-03-14 23:30 UTC')), '+05:30');

        $this->assertSame('2026-03-15T00:00:00+05:30', $twig->createTemplate('{{ today()|date("c") }}')->render());
    }

    public function testDatesAreReturnedInTheTimezoneOfTwig(): void
    {
        // the 14th for the clock, already the 15th where the templates are rendered
        $twig = $this->createEnvironment(new FrozenClock(new \DateTimeImmutable('2026-03-14 23:30:00 UTC')), 'Europe/Paris');
        $extension = $twig->getExtension(ClockExtension::class);

        $this->assertSame('2026-03-15T00:30:00+01:00', $extension->now($twig)->format('c'));
        $this->assertSame('2026-03-15T00:00:00+01:00', $extension->today($twig)->format('c'));
        $this->assertSame('2026-03-15 00:00', $twig->createTemplate('{{ today()|date("Y-m-d H:i") }}')->render());
    }

    public function testDatesFollowTheTimezoneOfTwigWhenItChanges(): void
    {
        $twig = $this->createEnvironment(new FrozenClock(new \DateTimeImmutable('2026-03-14 23:30:00 UTC')), 'UTC');
        $extension = $twig->getExtension(ClockExtension::class);

        $this->assertSame('2026-03-14T00:00:00+00:00', $extension->today($twig)->format('c'));

        $twig->getExtension(CoreExtension::class)->setTimezone('Asia/Tokyo');

        $this->assertSame('2026-03-15T00:00:00+09:00', $extension->today($twig)->format('c'));
    }

    public function testDatesCompareInTemplates(): void
    {
        $twig = $this->createEnvironment(new FrozenClock(new \DateTimeImmutable('2026-03-14 10:15:30 UTC')), 'UTC');
        $template = $twig->createTemplate('{{ due < today() ? "overdue" : (due < now() ? "due today" : "open") }}');

        $this->assertSame('overdue', $template->render(['due' => new \DateTimeImmutable('2026-03-13 23:59:59 UTC')]));
        $this->assertSame('due today', $template->render(['due' => new \DateTimeImmutable('2026-03-14 00:00:00 UTC')]));
        $this->assertSame('open', $template->render(['due' => new \DateTimeImmutable('2026-03-14 10:15:31 UTC')]));
    }

    public function testExtensionCanBeLoadedAsARuntime(): void
    {
        $created = false;
        $twig = new Environment(new ArrayLoader());
        $twig->getExtension(CoreExtension::class)->setTimezone('UTC');
        $twig->addExtension(new AttributeExtension(ClockExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            ClockExtension::class => static function () use (&$created): ClockExtension {
                $created = true;

                return new ClockExtension(new FrozenClock(new \DateTimeImmutable('2026-03-14 10:15:30 UTC')));
            },
        ]));

        $template = $twig->createTemplate('{{ "static" }}');
        $this->assertSame('static', $template->render());
        $this->assertFalse($created);

        $this->assertSame('2026-03-14 00:00', $twig->createTemplate('{{ today()|date("Y-m-d H:i") }}')->render());
        $this->assertTrue($created);
    }

    public function testSystemTimeIsUsedWithoutAClock(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension(new ClockExtension());

        $before = new \DateTimeImmutable();
        $now = $twig->getExtension(ClockExtension::class)->now($twig);

        $this->assertGreaterThanOrEqual($before, $now);
        $this->assertLessThanOrEqual(new \DateTimeImmutable(), $now);
    }

    private function createEnvironment(ClockInterface $clock, string $timezone): Environment
    {
        $twig = new Environment(new ArrayLoader());
        $twig->getExtension(CoreExtension::class)->setTimezone($timezone);
        $twig->addExtension(new ClockExtension($clock));

        return $twig;
    }
}

final class FrozenClock implements ClockInterface
{
    public function __construct(
        public \DateTimeImmutable $now,
    ) {
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }
}
