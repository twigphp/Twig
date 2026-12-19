<?php

namespace Twig\Tests\TokenParser;

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\PhpUnit\ExpectDeprecationTrait;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class FlushTokenParserTest extends TestCase
{
    use ExpectDeprecationTrait;

    /**
     * @group legacy
     */
    #[Group('legacy')]
    public function testFlushIsDeprecatedWhenYielding(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => "A\n{% flush %}B"]), ['use_yield' => true]);

        $this->expectDeprecation('Since twig/twig 3.32: Relying on the "flush" tag yielding an empty string when streaming a template is deprecated in "index" at line 2; it will yield a "Twig\Flush" instance in Twig 4.0.');

        $this->assertSame(["A\n", '', 'B'], iterator_to_array($twig->load('index')->stream(), false));
    }

    public function testFlushIsNotDeprecatedWhenEchoing(): void
    {
        $twig = new Environment(new ArrayLoader(['index' => 'A{% flush %}B']), ['use_yield' => false]);

        $this->assertSame('AB', $twig->render('index'));
    }
}
