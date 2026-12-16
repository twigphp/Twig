<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Extra\Html\Node;

use Twig\Attribute\FirstClassTwigCallableReady;
use Twig\Compiler;
use Twig\Error\SyntaxError;
use Twig\Extra\Html\HtmlExtension;
use Twig\Node\Expression\BlockReferenceExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\SupportDefinedTestTrait;
use Twig\Node\Expression\Unary\SpreadUnary;
use Twig\Node\Node;
use Twig\TwigFunction;
use Twig\Util\CallableArgumentsExtractor;

/**
 * Represents a block_data() call node.
 *
 * Returns the structured data exported by a block via block_export(),
 * instead of the rendered string returned by block().
 */
class BlockDataExpression extends FunctionExpression
{
    // FunctionExpression only supports the "defined" test for the "constant" function
    use SupportDefinedTestTrait;

    #[FirstClassTwigCallableReady]
    public function __construct(TwigFunction $function, Node $arguments, int $lineno)
    {
        parent::__construct($function, $arguments, $lineno);

        // never compiled: tells the optimizer to keep the "loop" variables, as for a block() call
        $this->setNode('block_reference', new BlockReferenceExpression(new ConstantExpression('', $lineno), null, $lineno));
    }

    public function compile(Compiler $compiler): void
    {
        foreach ($this->getNode('arguments') as $argument) {
            if ($argument instanceof SpreadUnary) {
                throw new SyntaxError('The "block_data" function does not support the spread operator.', $this->getTemplateLine(), $this->getSourceContext());
            }
        }

        $arguments = (new CallableArgumentsExtractor($this, $this->getAttribute('twig_callable')))->extractArguments($this->getNode('arguments'));
        $template = $arguments[1] ?? null;

        if ($this->isDefinedTestEnabled()) {
            $this->compileTemplate($compiler, $template);
            $compiler->raw('->hasBlock((string) ');
        } else {
            $compiler->raw(\sprintf('$this->extensions[\'%s\']->renderBlockData($this->env, ', HtmlExtension::class));
            $this->compileTemplate($compiler, $template);
            $compiler->raw(', ');
        }

        $compiler
            ->subcompile($arguments[0])
            ->raw(', $context')
        ;

        if (null === $template) {
            $compiler->raw(', $blocks');
        }

        $compiler->raw(')');
    }

    private function compileTemplate(Compiler $compiler, ?Node $template): void
    {
        if (null === $template) {
            $compiler->raw('$this');

            return;
        }

        $compiler
            ->raw('$this->load(')
            ->subcompile($template)
            ->raw(', ')
            ->repr($this->getTemplateLine())
            ->raw(')')
        ;
    }
}
