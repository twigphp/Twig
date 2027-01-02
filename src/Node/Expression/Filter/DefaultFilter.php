<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Node\Expression\Filter;

use Twig\Attribute\FirstClassTwigCallableReady;
use Twig\Compiler;
use Twig\Extension\CoreExtension;
use Twig\Extension\SandboxExtension;
use Twig\Node\EmptyNode;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\ArrayExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\GetAttrExpression;
use Twig\Node\Expression\Test\DefinedTest;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\Node;
use Twig\Template;
use Twig\TwigFilter;
use Twig\TwigTest;

/**
 * Returns the value or the default value when it is undefined or empty.
 *
 *  {{ var.foo|default('foo item on var is not defined') }}
 *
 * @author Fabien Potencier <fabien@symfony.com>
 */
class DefaultFilter extends FilterExpression
{
    /**
     * @param AbstractExpression $node
     */
    #[FirstClassTwigCallableReady]
    public function __construct(Node $node, TwigFilter|ConstantExpression $filter, Node $arguments, int $lineno)
    {
        parent::__construct($node, $filter, $arguments, $lineno);

        if ('default' === $this->getAttribute('name') && ($node instanceof ContextVariable || $node instanceof GetAttrExpression)) {
            $this->setNode('test', new DefinedTest(clone $node, new TwigTest('defined', null, ['always_allowed_in_sandbox' => true]), new EmptyNode(), $node->getTemplateLine()));
            $this->setNode('fallback', \count($arguments) ? clone $arguments->getNode('0') : new ConstantExpression('', $node->getTemplateLine()));
        }
    }

    public function compile(Compiler $compiler): void
    {
        if (!$this->hasNode('test')) {
            parent::compile($compiler);

            return;
        }

        $node = $this->getNode('node');
        $fallback = $this->getNode('fallback');
        if (
            GetAttrExpression::class === $node::class
            && $node->getAttribute('optimizable')
            && $node->hasNode('arguments')
            && $node->getNode('arguments') instanceof ArrayExpression
            && !\count($node->getNode('arguments'))
            && Template::ANY_CALL === $node->getAttribute('type')
            && ContextVariable::class === $node->getNode('node')::class
            && $node->getNode('attribute') instanceof ConstantExpression
            && \is_string($node->getNode('attribute')->getAttribute('value'))
            && $fallback instanceof ConstantExpression
            && \count($this->getNode('arguments')) <= 1
            && !$compiler->getEnvironment()->isStrictVariables()
            && !$compiler->getEnvironment()->hasExtension(SandboxExtension::class)
            && $this->hasAttribute('twig_callable')
            && [CoreExtension::class, 'default'] === $this->getAttribute('twig_callable')->getCallable()
        ) {
            // Non-strict lookup already returns null for missing attributes. Keep Twig's
            // normal lookup for objects with getters, including subclasses of stdClass.
            $var = $node->getNode('node');
            $key = $node->getNode('attribute');
            $compiler
                ->raw('CoreExtension::default(is_array(')
                ->subcompile($var)
                ->raw(') ? (')
                ->subcompile($var)
                ->raw('[')
                ->subcompile($key)
                ->raw('] ?? null) : (\get_debug_type(')
                ->subcompile($var)
                ->raw(') === \stdClass::class ? (')
                ->subcompile($var)
                ->raw('->{')
                ->subcompile($key)
                ->raw('} ?? null) : CoreExtension::getAttribute($this->env, $this->source, ')
                ->subcompile($var)
                ->raw(', ')
                ->subcompile($key)
                ->raw(', lineno: ')
                ->repr($var->getTemplateLine())
                ->raw(')), ')
                ->subcompile($fallback)
                ->raw(')')
            ;

            return;
        }

        $compiler->raw('((')->subcompile($this->getNode('test'))->raw(') ? (');
        parent::compile($compiler);
        $compiler->raw(') : (')->subcompile($fallback)->raw('))');
    }

    public function getStringCoercedChildNames(): array
    {
        return $this->hasNode('fallback') ? ['node', 'arguments', 'fallback'] : ['node', 'arguments'];
    }
}
