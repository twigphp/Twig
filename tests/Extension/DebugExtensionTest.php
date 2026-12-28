<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Tests\Extension;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extension\DebugExtension;
use Twig\Loader\ArrayLoader;

class DebugExtensionTest extends TestCase
{
    private string|false $htmlErrors;

    protected function setUp(): void
    {
        $this->htmlErrors = \ini_get('html_errors');
    }

    protected function tearDown(): void
    {
        ini_set('html_errors', $this->htmlErrors);
    }

    public function testDumpIsEscaped(): void
    {
        ini_set('html_errors', '0');

        $output = $this->render('{{ dump(foo) }}');

        $this->assertStringContainsString('&lt;b&gt;', $output);
        $this->assertStringNotContainsString('<b>', $output);
    }

    public function testDumpIsEscapedOnceWhenHtmlErrorsIsEnabled(): void
    {
        ini_set('html_errors', '1');

        $output = $this->render('{{ dump(foo) }}');

        $this->assertStringContainsString('&lt;b&gt;', $output);
        $this->assertStringNotContainsString('<b>', $output);
        $this->assertStringNotContainsString('&amp;lt;', $output);
    }

    public function testDumpIsNotEscapedWhenAutoescapingIsDisabled(): void
    {
        ini_set('html_errors', '0');

        $this->assertStringContainsString('<b>', $this->render('{% autoescape false %}{{ dump(foo) }}{% endautoescape %}'));
    }

    private function render(string $template): string
    {
        $twig = new Environment(new ArrayLoader(['index' => $template]), ['debug' => true]);
        $twig->addExtension(new DebugExtension());

        return $twig->render('index', ['foo' => '<b>']);
    }
}
