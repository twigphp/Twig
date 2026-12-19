<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Extra\Clock;

use Psr\Clock\ClockInterface;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Extension\CoreExtension;

/**
 * Gives templates the current time of a PSR-20 clock.
 *
 * The dates are returned in the timezone of the core extension, like the date() function does.
 * Without a clock, the system time is used.
 *
 * Register it directly with addExtension(), or as new AttributeExtension(ClockExtension::class)
 * together with a runtime loader to create it only when a template calls one of its functions.
 *
 * @author Oskar Stark <oskarstark@googlemail.com>
 */
final class ClockExtension extends AttributeExtension
{
    private ClockInterface $clock;

    public function __construct(?ClockInterface $clock = null)
    {
        $this->clock = $clock ?? new NativeClock();
    }

    /**
     * Returns the current time of the clock.
     */
    #[AsTwigFunction('now')]
    public function now(Environment $env): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone($env->getExtension(CoreExtension::class)->getTimezone());
    }

    /**
     * Returns the start of the current day of the clock.
     */
    #[AsTwigFunction('today')]
    public function today(Environment $env): \DateTimeImmutable
    {
        $now = $this->now($env);
        $midnight = (new \DateTimeImmutable('@0'))->setDate((int) $now->format('Y'), (int) $now->format('n'), (int) $now->format('j'))->getTimestamp();
        $nextMidnight = $midnight + 86400;

        // IANA offsets are less than a day, so the first instant must fall within this window
        $transitions = $now->getTimezone()->getTransitions($midnight - 86400, $nextMidnight);
        foreach ($transitions ?: [] as $i => $transition) {
            $start = max($transition['ts'], $midnight - $transition['offset']);
            $end = min($transitions[$i + 1]['ts'] ?? $nextMidnight, $nextMidnight - $transition['offset']);

            if ($start < $end) {
                // setTimestamp() on a named timezone may pick the later of two identical local times
                return $now->setTimezone(new \DateTimeZone('UTC'))->setTimestamp($start)->setTimezone($now->getTimezone());
            }
        }

        return $now->setTime(0, 0);
    }
}
