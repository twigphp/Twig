<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Extra\Html;

/**
 * Class Variant Authority (CVA) resolver.
 *
 * @author Mathéo Daninos <matheo.daninos@gmail.com>
 */
final class Cva
{
    private const MAX_CACHED_CLASS_LISTS = 1000;
    private const MAX_CACHED_CLASS_LIST_LENGTH = 2048;

    /**
     * @var array<string, string>
     */
    private static array $classListCache = [];

    /**
     * @var list<string|null>
     */
    private array $base;

    /**
     * @param string|list<string|null> $base The base classes to apply to the component
     */
    public function __construct(
        string|array $base = [],
        /**
         * The variants to apply based on recipes.
         *
         * Format: [variantCategory => [variantName => classes]]
         *
         * Example:
         *      'colors' => [
         *          'primary' => 'bleu-8000',
         *          'danger' => 'red-800 text-bold',
         *       ],
         *      'size' => [...],
         *
         * @var array<string, array<string, string|list<string>>>
         */
        private array $variants = [],

        /**
         * The compound variants to apply based on recipes.
         *
         * Format: [variantsCategory => ['variantName', 'variantName'], class: classes]
         *
         * Example:
         *   [
         *      'colors' => ['primary'],
         *      'size' => ['small'],
         *      'class' => 'text-red-500',
         *   ],
         *   [
         *      'size' => ['large'],
         *      'class' => 'font-weight-500',
         *   ]
         *
         * @var array<array<string, string|array<string>>>
         */
        private array $compoundVariants = [],

        /**
         * The default variants to apply if specific recipes aren't provided.
         *
         * Format: [variantCategory => variantName]
         *
         * Example:
         *     'colors' => 'primary',
         *
         * @var array<string, string|bool>
         */
        private array $defaultVariants = [],
    ) {
        $this->base = (array) $base;
        $this->variants = array_filter($variants, 'is_array');
    }

    public function apply(array $recipes, ?string ...$additionalClasses): string
    {
        $classes = $this->base;

        // Resolve recipes against variants
        foreach ($recipes as $recipeName => $recipeValue) {
            $recipeClasses = $this->variants[$recipeName][self::toVariantName($recipeValue)] ?? [];
            $classes = [...$classes, ...self::toList($recipeClasses)];
        }

        $defaultDependentClasses = [];
        foreach ($this->compoundVariants as $compound) {
            if (null === $match = $this->resolveCompoundVariant($compound, $recipes)) {
                continue;
            }

            [$compoundClasses, $usesDefault] = $match;
            // Compounds that already matched must keep their precedence relative to defaults
            if ($usesDefault) {
                $defaultDependentClasses = [...$defaultDependentClasses, ...$compoundClasses];
            } else {
                $classes = [...$classes, ...$compoundClasses];
            }
        }

        // Apply default variants if specific recipes aren't provided
        foreach ($this->defaultVariants as $defaultVariantName => $defaultVariantValue) {
            if (!isset($recipes[$defaultVariantName])) {
                $variantClasses = $this->variants[$defaultVariantName][self::toVariantName($defaultVariantValue)] ?? [];
                $classes = [...$classes, ...self::toList($variantClasses)];
            }
        }
        $classes = [...$classes, ...$defaultDependentClasses, ...array_values($additionalClasses)];

        $classes = implode(' ', array_filter($classes, 'is_string'));

        if (isset(self::$classListCache[$classes])) {
            return self::$classListCache[$classes];
        }

        $uniqueClasses = implode(' ', array_unique(preg_split('#\s+#', $classes, -1, \PREG_SPLIT_NO_EMPTY) ?: []));

        if (\strlen($classes) > self::MAX_CACHED_CLASS_LIST_LENGTH) {
            return $uniqueClasses;
        }

        if (\count(self::$classListCache) >= self::MAX_CACHED_CLASS_LISTS) {
            self::$classListCache = [];
        }

        return self::$classListCache[$classes] = $uniqueClasses;
    }

    private static function toVariantName(mixed $value): mixed
    {
        if (\is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return $value ?? '';
    }

    /**
     * @return array{array, bool}|null The matching classes and whether the match used a default
     */
    private function resolveCompoundVariant(array $compound, array $recipes): ?array
    {
        $usesDefault = false;
        foreach ($compound as $compoundName => $compoundValues) {
            if ('class' === $compoundName) {
                continue;
            }
            $recipeValue = $recipes[$compoundName] ?? $this->defaultVariants[$compoundName] ?? null;
            if (null === $recipeValue || !\in_array($recipeValue, self::toList($compoundValues), true)) {
                return null;
            }
            $usesDefault = $usesDefault || !isset($recipes[$compoundName]);
        }

        return [self::toList($compound['class'] ?? null), $usesDefault];
    }

    private static function toList(mixed $value): array
    {
        if (null === $value) {
            return [];
        }

        return \is_array($value) ? $value : [$value];
    }
}
