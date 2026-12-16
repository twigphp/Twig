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

use Twig\Compiler;
use Twig\Extra\Html\HtmlExtension;
use Twig\Node\Expression\FunctionExpression;

/**
 * Represents a block_export() call node.
 *
 * The data is only evaluated while block_data() renders the block,
 * so that rendering the block as usual does not compute it.
 */
class BlockExportExpression extends FunctionExpression
{
    public function compile(Compiler $compiler): void
    {
        $compiler->raw(\sprintf('($this->extensions[\'%s\']->isExportingBlockData($this->env) ? ', HtmlExtension::class));
        parent::compile($compiler);
        $compiler->raw(' : null)');
    }
}
