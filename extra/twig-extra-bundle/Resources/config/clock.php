<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Psr\Clock\ClockInterface;
use Twig\Extra\Clock\ClockExtension;

return static function (ContainerConfigurator $container): void {
    $container->services()
        ->set('twig.extension.clock', ClockExtension::class)
            ->args([service(ClockInterface::class)->nullOnInvalid()])
            ->tag('twig.extension')
    ;
};
