<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Node\Expression;

use Twig\Compiler;
use Twig\Error\SyntaxError;
use Twig\Node\Expression\Variable\AssignContextVariable;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\Node;
use Twig\Template;

/**
 * Represents an arrow function.
 *
 * @author Fabien Potencier <fabien@symfony.com>
 */
class ArrowFunctionExpression extends AbstractExpression
{
    public function __construct(AbstractExpression $expr, Node $names, $lineno)
    {
        if ($names instanceof ContextVariable) {
            $names = new ListExpression([new AssignContextVariable($names->getAttribute('name'), $names->getTemplateLine())], $lineno);
        }

        if (!$names instanceof ListExpression) {
            throw new SyntaxError('The arrow function argument must be a list of variables or a single variable.', $names->getTemplateLine(), $names->getSourceContext());
        }

        parent::__construct(['expr' => $expr, 'names' => $names], [], $lineno);
    }

    public function compile(Compiler $compiler): void
    {
        $names = $this->getNode('names');
        $expr = $this->getNode('expr');
        $compiler
            ->addDebugInfo($this)
            ->raw('function (')
            ->subcompile($names)
        ;

        if ($this->isParameterLookup($expr, $names)) {
            // Read the parameter directly for "item => item.name". Only write to
            // the captured context if an existing entry could be a PHP reference.
            $expr = clone $expr;
            $expr->getNode('node')->setAttribute('arrow_parameter', true);
            $name = $expr->getNode('node')->getAttribute('name');
            $compiler
                ->raw(') use ($context) { if (array_key_exists(')
                ->string($name)
                ->raw(', $context)) { ')
                ->subcompile($names->getNode('0'))
                ->raw(' = $__'.$name.'__; } return ')
                ->subcompile($expr)
                ->raw('; }')
            ;

            return;
        }

        $compiler->raw(') use ($context, $macros) { ');
        foreach ($names as $name) {
            $compiler
                ->raw('$context["')
                ->raw($name->getAttribute('name'))
                ->raw('"] = $__')
                ->raw($name->getAttribute('name'))
                ->raw('__; ')
            ;
        }
        $compiler
            ->raw('return ')
            ->subcompile($expr)
            ->raw('; }')
        ;
    }

    private function isParameterLookup(Node $expr, Node $names): bool
    {
        if (ListExpression::class !== $names::class
            || 1 !== \count($names)
            || !$names->hasNode('0')
            || AssignContextVariable::class !== $names->getNode('0')::class
        ) {
            return false;
        }

        $name = $names->getNode('0')->getAttribute('name');

        return GetAttrExpression::class === $expr::class
            && Template::ANY_CALL === $expr->getAttribute('type')
            && $expr->getAttribute('optimizable')
            && ContextVariable::class === $expr->getNode('node')::class
            && $name === $expr->getNode('node')->getAttribute('name')
            && !\in_array($name, ['_context', '_self', '_charset'], true)
            && ConstantExpression::class === $expr->getNode('attribute')::class
            && $expr->hasNode('arguments')
            && ArrayExpression::class === $expr->getNode('arguments')::class
            && !\count($expr->getNode('arguments'));
    }
}
