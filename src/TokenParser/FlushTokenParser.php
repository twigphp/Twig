<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\TokenParser;

use Twig\Node\FlushNode;
use Twig\Node\Node;
use Twig\Token;

/**
 * Flushes the output to the client.
 *
 * @see flush()
 *
 * @internal
 */
final class FlushTokenParser extends AbstractTokenParser
{
    public function parse(Token $token): Node
    {
        $stream = $this->parser->getStream();
        if ($this->parser->getEnvironment()->useYield()) {
            trigger_deprecation('twig/twig', '3.32', \sprintf('Relying on the "flush" tag yielding an empty string when streaming a template is deprecated in "%s" at line %d; it will yield a "Twig\Flush" instance in Twig 4.0.', $stream->getSourceContext()->getName(), $token->getLine()));
        }

        $stream->expect(Token::BLOCK_END_TYPE);

        return new FlushNode($token->getLine());
    }

    public function getTag(): string
    {
        return 'flush';
    }
}
