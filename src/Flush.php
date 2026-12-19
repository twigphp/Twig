<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig;

/**
 * Marks where a template asks to flush the output when streaming it.
 *
 * @author Fabien Potencier <fabien@symfony.com>
 */
final class Flush implements \Stringable
{
    public function __toString(): string
    {
        return '';
    }
}
