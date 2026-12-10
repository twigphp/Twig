<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig;

/**
 * @author Fabien Potencier <fabien@symfony.com>
 */
interface TwigCallableInterface extends \Stringable
{
    public function getName(): string;

    public function getType(): string;

    public function getDynamicName(): string;

    /**
     * @return callable|array{class-string, string}|null
     */
    public function getCallable();

    public function getNodeClass(): string;

    public function needsCharset(): bool;

    public function needsEnvironment(): bool;

    public function needsContext(): bool;

    public function needsIsSandboxed(): bool;

    public function isAlwaysAllowedInSandbox(): bool;

    /**
     * @param string       $name        The name used in the template
     * @param string       $dynamicName The registered name containing the wildcards
     * @param list<string> $arguments   The wildcard matches in pattern order
     */
    public function withDynamicArguments(string $name, string $dynamicName, array $arguments): self;

    /**
     * @return list<string> The wildcard matches, or an empty list for an unresolved or fixed name
     */
    public function getArguments(): array;

    public function isVariadic(): bool;

    public function isDeprecated(): bool;

    public function getMinimalNumberOfRequiredArguments(): int;
}
