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
     * Returns the current day of the clock, at midnight.
     */
    #[AsTwigFunction('today')]
    public function today(Environment $env): \DateTimeImmutable
    {
        return $this->now($env)->setTime(0, 0);
    }
}
