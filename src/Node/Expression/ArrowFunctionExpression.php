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

        if (null !== $optimized = $this->optimizeParameters($expr, $names)) {
            $compiler->raw(') use ($context) { ');
            foreach ($names as $parameter) {
                // A captured entry can be a PHP reference, even one shared by two parameters.
                $name = $parameter->getAttribute('name');
                $compiler
                    ->raw('if (array_key_exists(')
                    ->string($name)
                    ->raw(', $context)) { ')
                    ->subcompile($parameter)
                    ->raw(' = $__'.$name.'__; $__'.$name.'__ =& ')
                    ->subcompile($parameter)
                    ->raw('; } ')
                ;
            }
            $compiler->raw('return ')->subcompile($optimized)->raw('; }');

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

    private function optimizeParameters(Node $expr, Node $names): ?Node
    {
        if (ListExpression::class !== $names::class || !\count($names) || \count($names) > 2) {
            return null;
        }

        $parameters = [];
        foreach ($names as $parameter) {
            if (AssignContextVariable::class !== $parameter::class) {
                return null;
            }
            $parameters[] = $parameter->getAttribute('name');
        }

        if (GetAttrExpression::class === $expr::class) {
            $operands = [$expr];
        } elseif (\in_array($expr::class, [
            Binary\EqualBinary::class, Binary\NotEqualBinary::class,
            Binary\GreaterBinary::class, Binary\GreaterEqualBinary::class,
            Binary\LessBinary::class, Binary\LessEqualBinary::class,
            Binary\SpaceshipBinary::class, Binary\AddBinary::class,
            Binary\SubBinary::class, Binary\MulBinary::class, Binary\DivBinary::class,
        ], true)) {
            $operands = ['left' => $expr->getNode('left'), 'right' => $expr->getNode('right')];
        } else {
            return null;
        }

        // Only accept operands that cannot inspect the entire context or call a macro.
        $locals = [];
        foreach ($operands as $side => $operand) {
            if (ConstantExpression::class === $operand::class) {
                continue;
            }

            if ($this->isSimpleLookup($operand)) {
                $operand = $operand->getNode('node');
            }
            if (ContextVariable::class !== $operand::class || \in_array($name = $operand->getAttribute('name'), ['_context', '_self', '_charset'], true)) {
                return null;
            }
            if (\in_array($name, $parameters, true)) {
                $locals[] = $side;
            }
        }

        if (!$locals) {
            return null;
        }

        $copy = clone $expr;
        foreach ($locals as $side) {
            $operand = $copy instanceof GetAttrExpression ? $copy : $copy->getNode($side);
            $variable = $operand instanceof GetAttrExpression ? $operand->getNode('node') : $operand;
            $variable->setAttribute('arrow_parameter', true);
        }

        return $copy;
    }

    private function isSimpleLookup(Node $expr): bool
    {
        return GetAttrExpression::class === $expr::class
            && Template::ANY_CALL === $expr->getAttribute('type')
            && $expr->getAttribute('optimizable')
            && ConstantExpression::class === $expr->getNode('attribute')::class
            && $expr->hasNode('arguments')
            && ArrayExpression::class === $expr->getNode('arguments')::class
            && !\count($expr->getNode('arguments'));
    }
}
