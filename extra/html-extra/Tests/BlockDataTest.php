<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Extra\Html\Tests;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extra\Html\HtmlExtension;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

class BlockDataTest extends TestCase
{
    public function testBlockDataStopsExportingWhenTheBlockThrows(): void
    {
        $twig = new Environment(new ArrayLoader([
            'failing' => '{% extends "base" %}{% block foo %}{{ undefined_variable }}{% endblock %}',
            'base' => '{{ block_data("foo").id }}',
            'plain' => '{% do block_export(undefined_variable) %}rendered',
        ]), ['strict_variables' => true]);
        $twig->addExtension(new HtmlExtension());

        try {
            $twig->render('failing');
            $this->fail('block_data() lets the error thrown by the block through');
        } catch (RuntimeError $e) {
            $this->assertStringContainsString('undefined_variable', $e->getMessage());
        }

        $this->assertSame('rendered', $twig->render('plain'));
    }

    public function testBlockDataIgnoresTheDataExportedInAnotherEnvironmentSharingTheExtension(): void
    {
        $extension = new HtmlExtension();

        $other = new Environment(new ArrayLoader(['other' => '{% do block_export({id: "other"}) %}']));
        $other->addExtension($extension);

        $twig = new Environment(new ArrayLoader([
            'index' => '{% extends "base" %}{% block foo %}{% do block_export({id: "main"}) %}{{ render_other() }}{% endblock %}',
            'base' => '{{ block_data("foo").id }}',
        ]));
        $twig->addExtension($extension);
        $twig->addFunction(new TwigFunction('render_other', static fn () => $other->render('other')));

        $this->assertSame('main', $twig->render('index'));
    }
}
