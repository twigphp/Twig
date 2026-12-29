<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Sandbox;

use Twig\Source;

/**
 * Enforces a security policy at runtime.
 *
 * Compiled templates and Twig internals resolve the checker via
 * SandboxExtension::getChecker().
 *
 * @author Fabien Potencier <fabien@symfony.com>
 *
 * @internal
 */
final class SecurityChecker
{
    private bool $sandboxed = false;
    private int $sandboxDepth = 0;

    public function __construct(
        private SecurityPolicyInterface $policy,
        private bool $sandboxedGlobally = false,
        private ?SourcePolicyInterface $sourcePolicy = null,
    ) {
    }

    /**
     * Toggles the sandbox mode for the deprecated SandboxExtension::enableSandbox()
     * and SandboxExtension::disableSandbox() methods.
     *
     * To be removed in 4.0 together with the $sandboxed state: a sandbox
     * environment is permanently sandboxed.
     */
    public function setSandboxed(bool $sandboxed): void
    {
        $this->sandboxed = $sandboxed;
    }

    /**
     * Enters a section sandboxed by the deprecated "sandbox" tag or "sandboxed"
     * argument of the "include" function.
     *
     * Sections are counted, so that a render leaving its section doesn't disable
     * the sandbox for other renders that run interleaved, for example in fibers.
     *
     * To be removed in 4.0 together with the legacy stateful mechanisms.
     */
    public function enterSandbox(): void
    {
        ++$this->sandboxDepth;
    }

    /**
     * Leaves a section entered with enterSandbox().
     *
     * To be removed in 4.0 together with the legacy stateful mechanisms.
     */
    public function leaveSandbox(): void
    {
        --$this->sandboxDepth;
    }

    public function isSandboxed(?Source $source = null): bool
    {
        return $this->sandboxedGlobally || $this->sandboxed || 0 < $this->sandboxDepth || $this->isSourceSandboxed($source);
    }

    /**
     * To be removed in 4.0: only the deprecated SandboxExtension::isSandboxedGlobally() uses it.
     */
    public function isSandboxedGlobally(): bool
    {
        return $this->sandboxedGlobally;
    }

    /**
     * To be removed in 4.0 together with the deprecated SourcePolicyInterface.
     */
    private function isSourceSandboxed(?Source $source): bool
    {
        if (null === $source || null === $this->sourcePolicy) {
            return false;
        }

        return $this->sourcePolicy->enableSandbox($source);
    }

    /**
     * To be removed in 4.0: a sandbox policy is fixed at construction.
     */
    public function setSecurityPolicy(SecurityPolicyInterface $policy): void
    {
        $this->policy = $policy;
    }

    public function getSecurityPolicy(): SecurityPolicyInterface
    {
        return $this->policy;
    }

    /**
     * $source can only be null when called through the deprecated
     * SandboxExtension::checkSecurity() method; type it Source in 4.0.
     */
    public function checkSecurity(array $tags, array $filters, array $functions, array $tests, ?Source $source): void
    {
        if (!$this->isSandboxed($source)) {
            return;
        }

        try {
            if ((new \ReflectionMethod($this->policy, 'checkSecurity'))->getNumberOfParameters() >= 4) {
                $this->policy->checkSecurity($tags, $filters, $functions, $tests);

                return;
            }

            trigger_deprecation('twig/twig', '3.28', 'The "%s::checkSecurity()" method will take a 4th "array $tests" argument in 4.0; not declaring it is deprecated.', $this->policy::class);

            $this->policy->checkSecurity($tags, $filters, $functions);
        } catch (SecurityError $e) {
            $e->setSourceContext($source);

            throw $e;
        }
    }

    public function checkMethodAllowed(mixed $obj, mixed $method, int $lineno = -1, ?Source $source = null): void
    {
        if ($this->isSandboxed($source)) {
            try {
                $this->policy->checkMethodAllowed($obj, $method);
            } catch (SecurityNotAllowedMethodError $e) {
                $e->setSourceContext($source);
                $e->setTemplateLine($lineno);

                throw $e;
            }
        }
    }

    public function checkPropertyAllowed(mixed $obj, mixed $property, int $lineno = -1, ?Source $source = null): void
    {
        if ($this->isSandboxed($source)) {
            try {
                $this->policy->checkPropertyAllowed($obj, $property);
            } catch (SecurityNotAllowedPropertyError $e) {
                $e->setSourceContext($source);
                $e->setTemplateLine($lineno);

                throw $e;
            }
        }
    }

    /**
     * @throws SecurityNotAllowedMethodError
     */
    public function ensureToStringAllowed(mixed $obj, int $lineno = -1, ?Source $source = null): mixed
    {
        return $this->doEnsureToStringAllowed($obj, $lineno, $source, new \SplObjectStorage());
    }

    /**
     * Materializes a spread operand and runs the policy on every element.
     *
     * @throws SecurityNotAllowedMethodError
     */
    public function ensureSpreadAllowed(iterable $obj, int $lineno = -1, ?Source $source = null): array
    {
        $seen = new \SplObjectStorage();
        if ($obj instanceof \Traversable) {
            $seen[$obj] = true;
            $obj = [...$obj];
        }

        $this->ensureToStringAllowedForArray($obj, $lineno, $source, $seen);

        return $obj;
    }

    private function doEnsureToStringAllowed(mixed $obj, int $lineno, ?Source $source, \SplObjectStorage $seen): mixed
    {
        if (\is_array($obj)) {
            $this->ensureToStringAllowedForArray($obj, $lineno, $source, $seen);

            return $obj;
        }

        if (!$this->isSandboxed($source)) {
            return $obj;
        }

        if ($obj instanceof \Stringable) {
            try {
                $this->policy->checkMethodAllowed($obj, '__toString');
            } catch (SecurityNotAllowedMethodError $e) {
                $e->setSourceContext($source);
                $e->setTemplateLine($lineno);

                throw $e;
            }
        }

        // Elements yielded by a Traversable may be string-coerced downstream
        // (e.g. by `join`/`replace`), bypassing the policy. Check them now.
        if ($obj instanceof \Traversable) {
            if (isset($seen[$obj])) {
                return $obj;
            }
            $seen[$obj] = true;

            // IteratorAggregate::getIterator() is idempotent, so we can walk
            // the elements and return the original object: host code typed
            // against a specific class (e.g. FormView) keeps working.
            if ($obj instanceof \IteratorAggregate) {
                foreach ($obj as $v) {
                    $this->doEnsureToStringAllowed($v, $lineno, $source, $seen);
                }

                return $obj;
            }

            // Single-pass Iterator/Generator: materialize to validate.
            $keys = $values = [];
            foreach ($obj as $key => $value) {
                $keys[] = $key;
                $values[] = $value;
            }
            $this->ensureToStringAllowedForArray($values, $lineno, $source, $seen);

            if (!$obj instanceof \Stringable) {
                return self::replay($keys, $values);
            }
        }

        return $obj;
    }

    /**
     * Returns the items as an array, or as a rewindable iterator when an array cannot hold all of them with their keys.
     */
    private static function replay(array $keys, array $values): iterable
    {
        $array = [];
        foreach ($keys as $i => $key) {
            if (!\is_int($key) && !\is_string($key)) {
                break;
            }
            $array[$key] = $values[$i];
        }

        if (\count($array) === \count($values)) {
            return $array;
        }

        return new class($keys, $values) implements \Iterator {
            private int $position = 0;

            public function __construct(
                private array $keys,
                private array $values,
            ) {
            }

            public function current(): mixed
            {
                return $this->values[$this->position];
            }

            public function key(): mixed
            {
                return $this->keys[$this->position];
            }

            public function next(): void
            {
                ++$this->position;
            }

            public function rewind(): void
            {
                $this->position = 0;
            }

            public function valid(): bool
            {
                return $this->position < \count($this->keys);
            }
        };
    }

    private function ensureToStringAllowedForArray(array $obj, int $lineno, ?Source $source, \SplObjectStorage $seen, array &$stack = []): void
    {
        foreach ($obj as $k => $v) {
            if (!$v && !\is_object($v)) {
                continue;
            }

            if (!\is_array($v)) {
                $this->doEnsureToStringAllowed($v, $lineno, $source, $seen);
                continue;
            }

            if ($r = \ReflectionReference::fromArrayElement($obj, $k)) {
                if (isset($stack[$r->getId()])) {
                    continue;
                }

                $stack[$r->getId()] = true;
            }

            $this->ensureToStringAllowedForArray($v, $lineno, $source, $seen, $stack);
        }
    }
}
