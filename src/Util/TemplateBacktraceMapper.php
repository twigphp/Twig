<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Util;

use Twig\Error\LoaderError;
use Twig\Loader\LoaderInterface;
use Twig\Template;

/**
 * Replaces the file and line of the frames of a backtrace that point to a
 * compiled template with the template path and line.
 *
 * The loader resolves the path of templates compiled outside debug mode when
 * the backtrace has no template objects. When there is no path, like for
 * templates loaded from a database, the "file" key holds the template name
 * instead.
 *
 * Mapped frames get a "template" key with the template name, so that they
 * can be displayed consistently. The frames of the block methods also get a
 * "block" key with the block name. For these frames, the "file" key is
 * replaced by the template path (or the template name when the loader has no
 * path) and the "line" key by the template line where the block is declared.
 * The other keys of the frames are left untouched.
 */
final class TemplateBacktraceMapper
{
    /**
     * @var array<class-string<Template>, Template|null>
     */
    private array $templates = [];

    /**
     * @var array<string, string>
     */
    private array $paths = [];

    /**
     * @var array<string, true>
     */
    private array $resolvingPaths = [];

    public function __construct(
        private LoaderInterface $loader,
    ) {
    }

    /**
     * @param list<array{class?: string, function?: string, file?: string, line?: int, object?: object}> $trace
     *
     * @return list<array{class?: string, function?: string, file?: string, line?: int, object?: object, template?: string, block?: string}> The "file" key of a mapped frame is the template path, or the template name when there is none
     */
    public function map(array $trace): array
    {
        foreach ($trace as $index => $frame) {
            $caller = $trace[$index + 1] ?? [];
            $class = $caller['class'] ?? null;

            $this->addTemplateInfo($trace[$index], $frame);

            if (!isset($frame['file'], $frame['line'], $class)) {
                continue;
            }

            $template = $caller['object'] ?? $this->createTemplate($class);
            if (!$template instanceof Template) {
                continue;
            }

            if ((new \ReflectionObject($template))->getFileName() !== $frame['file']) {
                continue;
            }

            $line = $template->getTemplateLineForCodeLine($frame['line']);
            if (null === $line) {
                continue;
            }

            $trace[$index]['file'] = $this->getPath($template) ?: $template->getTemplateName();
            $trace[$index]['line'] = $line;
            $trace[$index]['template'] = $template->getTemplateName();
        }

        return $trace;
    }

    /**
     * @param array<string, mixed> $mapped
     * @param array<string, mixed> $frame
     */
    private function addTemplateInfo(array &$mapped, array $frame): void
    {
        $class = $frame['class'] ?? null;
        if (null === $class) {
            return;
        }

        $template = $frame['object'] ?? $this->createTemplate($class);
        if (!$template instanceof Template || $template::class !== $class) {
            return;
        }

        $function = $frame['function'] ?? '';
        if (!str_starts_with($function, 'block_')) {
            return;
        }

        $mapped['template'] = $template->getTemplateName();
        $mapped['block'] = substr($function, \strlen('block_'));

        // The file of block frames is the call site of the method in the
        // engine, which has no meaning for the developer. It is replaced by
        // the template path. The line points to the engine too and is
        // replaced by the template line where the block is declared.
        $mapped['file'] = $this->getPath($template) ?: $template->getTemplateName();
        unset($mapped['line']);
        if (method_exists($template, $function)) {
            $codeLine = (new \ReflectionMethod($template, $function))->getStartLine();
            if (null !== $line = $template->getTemplateLineForCodeLine($codeLine)) {
                $mapped['line'] = $line;
            }
        }
    }

    private function getPath(Template $template): string
    {
        $name = $template->getTemplateName();
        if (isset($this->resolvingPaths[$name])) {
            return '';
        }

        $this->resolvingPaths[$name] = true;
        try {
            if ('' !== $path = $template->getSourceContext()->getPath()) {
                return $path;
            }

            return $this->paths[$name] ??= $this->loader->getSourceContext($name)->getPath();
        } catch (LoaderError) {
            return $this->paths[$name] = '';
        } finally {
            unset($this->resolvingPaths[$name]);
        }
    }

    /**
     * Creates an instance of a compiled template class without running its
     * constructor, as the debug info and the source context do not depend on
     * the state of the template.
     */
    private function createTemplate(string $class): ?Template
    {
        if (!is_subclass_of($class, Template::class)) {
            return null;
        }

        return $this->templates[$class] ??= (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }
}
