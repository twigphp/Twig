<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

$twig = new Environment(new ArrayLoader(['index' => 'plain text']));
$twig->addFunction(new TwigFunction('unused', static fn (float $value = 0.1): string => (string) $value));

echo $twig->render('index');
