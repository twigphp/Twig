<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Extension;

use Twig\Environment;
use Twig\Markup;
use Twig\Template;
use Twig\TemplateWrapper;
use Twig\TwigFunction;

final class DebugExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('dump', [self::class, 'dump'], ['needs_context' => true, 'needs_environment' => true, 'is_variadic' => true]),
        ];
    }

    /**
     * @internal
     */
    public static function dump(Environment $env, $context, ...$vars)
    {
        if (!$env->isDebug()) {
            return;
        }

        ob_start();

        if (!$vars) {
            $vars = [];
            foreach ($context as $key => $value) {
                if (!$value instanceof Template && !$value instanceof TemplateWrapper) {
                    $vars[$key] = $value;
                }
            }

            var_dump($vars);
        } else {
            var_dump(...$vars);
        }

        $dump = ob_get_clean();

        // Xdebug overrides var_dump() in develop mode and returns HTML when html_errors is enabled
        if (\extension_loaded('xdebug') && \in_array('develop', xdebug_info('mode'), true) && filter_var(\ini_get('html_errors'), \FILTER_VALIDATE_BOOLEAN)) {
            return new Markup($dump, $env->getCharset(), ['html']);
        }

        return $dump;
    }
}
