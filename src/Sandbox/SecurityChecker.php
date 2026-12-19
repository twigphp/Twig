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

use Twig\Markup;
use Twig\Runtime\LoopContext;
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
    /**
     * Methods of the objects Twig itself exposes to templates, allowed whatever the security policy is.
     */
    private const ALWAYS_ALLOWED_METHODS = [
        LoopContext::class => [
            'cycle',
            'getdepth',
            'getdepth0',
            'getindex',
            'getindex0',
            'getlength',
            'getnext',
            'getparent',
            'getprevious',
            'getrevindex',
            'getrevindex0',
            'haschanged',
            'isfirst',
            'islast',
        ],
    ];

    public function __construct(
        private SecurityPolicyInterface $policy,
        private bool $sandboxed = false,
    ) {
    }

    public function isSandboxed(): bool
    {
        return $this->sandboxed;
    }

    public function setSecurityPolicy(SecurityPolicyInterface $policy): void
    {
        $this->policy = $policy;
    }

    public function getSecurityPolicy(): SecurityPolicyInterface
    {
        return $this->policy;
    }

    public function checkSecurity(array $tags, array $filters, array $functions, array $tests, Source $source): void
    {
        if (!$this->isSandboxed()) {
            return;
        }

        try {
            $this->policy->checkSecurity($tags, $filters, $functions, $tests);
        } catch (SecurityError $e) {
            $e->setSourceContext($source);

            throw $e;
        }
    }

    public function checkMethodAllowed(mixed $obj, mixed $method, int $lineno = -1, ?Source $source = null): void
    {
        if ($this->isSandboxed() && !\in_array(strtolower($method), self::ALWAYS_ALLOWED_METHODS[$obj::class] ?? [], true)) {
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
        if ($this->isSandboxed()) {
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

        if (!$this->isSandboxed()) {
            return $obj;
        }

        // Markup carries content that Twig already considers safe, so its
        // __toString() is always allowed, whatever the security policy is.
        if ($obj instanceof \Stringable && !$obj instanceof Markup) {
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
            if (!$v) {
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
