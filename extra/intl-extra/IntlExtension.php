<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Extra\Intl;

use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Currencies;
use Symfony\Component\Intl\Exception\MissingResourceException;
use Symfony\Component\Intl\Languages;
use Symfony\Component\Intl\Locales;
use Symfony\Component\Intl\Scripts;
use Symfony\Component\Intl\Timezones;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;
use Twig\Extension\CoreExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class IntlExtension extends AbstractExtension
{
    private static function availableDateFormats(): array
    {
        static $formats = null;

        if (null !== $formats) {
            return $formats;
        }

        $formats = [
            'none' => \IntlDateFormatter::NONE,
            'short' => \IntlDateFormatter::SHORT,
            'medium' => \IntlDateFormatter::MEDIUM,
            'long' => \IntlDateFormatter::LONG,
            'full' => \IntlDateFormatter::FULL,
        ];

        // Assuming that each `RELATIVE_*` constant are defined when one of them is.
        if (\defined('IntlDateFormatter::RELATIVE_FULL')) {
            $formats = array_merge($formats, [
                'relative_short' => \IntlDateFormatter::RELATIVE_SHORT,
                'relative_medium' => \IntlDateFormatter::RELATIVE_MEDIUM,
                'relative_long' => \IntlDateFormatter::RELATIVE_LONG,
                'relative_full' => \IntlDateFormatter::RELATIVE_FULL,
            ]);
        }

        return $formats;
    }

    private static function availableListTypes(): array
    {
        static $types = null;

        if (null !== $types) {
            return $types;
        }

        $types = [
            'and' => \IntlListFormatter::TYPE_AND,
            'or' => \IntlListFormatter::TYPE_OR,
            'units' => \IntlListFormatter::TYPE_UNITS,
        ];

        return $types;
    }

    private static function availableListWidths(): array
    {
        static $widths = null;

        if (null !== $widths) {
            return $widths;
        }

        $widths = [
            'wide' => \IntlListFormatter::WIDTH_WIDE,
            'short' => \IntlListFormatter::WIDTH_SHORT,
            'narrow' => \IntlListFormatter::WIDTH_NARROW,
        ];

        return $widths;
    }

    private static function availableRangeCollapses(): array
    {
        return [
            'auto' => \IntlNumberRangeFormatter::COLLAPSE_AUTO,
            'none' => \IntlNumberRangeFormatter::COLLAPSE_NONE,
            'unit' => \IntlNumberRangeFormatter::COLLAPSE_UNIT,
            'all' => \IntlNumberRangeFormatter::COLLAPSE_ALL,
        ];
    }

    private static function availableRangeIdentityFallbacks(): array
    {
        return [
            'single_value' => \IntlNumberRangeFormatter::IDENTITY_FALLBACK_SINGLE_VALUE,
            'approximately_or_single_value' => \IntlNumberRangeFormatter::IDENTITY_FALLBACK_APPROXIMATELY_OR_SINGLE_VALUE,
            'approximately' => \IntlNumberRangeFormatter::IDENTITY_FALLBACK_APPROXIMATELY,
            'range' => \IntlNumberRangeFormatter::IDENTITY_FALLBACK_RANGE,
        ];
    }

    private const TIME_FORMATS = [
        'none' => \IntlDateFormatter::NONE,
        'short' => \IntlDateFormatter::SHORT,
        'medium' => \IntlDateFormatter::MEDIUM,
        'long' => \IntlDateFormatter::LONG,
        'full' => \IntlDateFormatter::FULL,
    ];
    private const NUMBER_TYPES = [
        'default' => \NumberFormatter::TYPE_DEFAULT,
        'int32' => \NumberFormatter::TYPE_INT32,
        'int64' => \NumberFormatter::TYPE_INT64,
        'double' => \NumberFormatter::TYPE_DOUBLE,
    ];
    private const NUMBER_STYLES = [
        'decimal' => \NumberFormatter::DECIMAL,
        'currency' => \NumberFormatter::CURRENCY,
        'percent' => \NumberFormatter::PERCENT,
        'scientific' => \NumberFormatter::SCIENTIFIC,
        'spellout' => \NumberFormatter::SPELLOUT,
        'ordinal' => \NumberFormatter::ORDINAL,
        'duration' => \NumberFormatter::DURATION,
    ];
    private const NUMBER_ATTRIBUTES = [
        'grouping_used' => \NumberFormatter::GROUPING_USED,
        'decimal_always_shown' => \NumberFormatter::DECIMAL_ALWAYS_SHOWN,
        'max_integer_digit' => \NumberFormatter::MAX_INTEGER_DIGITS,
        'min_integer_digit' => \NumberFormatter::MIN_INTEGER_DIGITS,
        'integer_digit' => \NumberFormatter::INTEGER_DIGITS,
        'max_fraction_digit' => \NumberFormatter::MAX_FRACTION_DIGITS,
        'min_fraction_digit' => \NumberFormatter::MIN_FRACTION_DIGITS,
        'fraction_digit' => \NumberFormatter::FRACTION_DIGITS,
        'multiplier' => \NumberFormatter::MULTIPLIER,
        'grouping_size' => \NumberFormatter::GROUPING_SIZE,
        'rounding_mode' => \NumberFormatter::ROUNDING_MODE,
        'rounding_increment' => \NumberFormatter::ROUNDING_INCREMENT,
        'format_width' => \NumberFormatter::FORMAT_WIDTH,
        'padding_position' => \NumberFormatter::PADDING_POSITION,
        'secondary_grouping_size' => \NumberFormatter::SECONDARY_GROUPING_SIZE,
        'significant_digits_used' => \NumberFormatter::SIGNIFICANT_DIGITS_USED,
        'min_significant_digits_used' => \NumberFormatter::MIN_SIGNIFICANT_DIGITS,
        'max_significant_digits_used' => \NumberFormatter::MAX_SIGNIFICANT_DIGITS,
        'lenient_parse' => \NumberFormatter::LENIENT_PARSE,
    ];
    private const NUMBER_ROUNDING_ATTRIBUTES = [
        'ceiling' => \NumberFormatter::ROUND_CEILING,
        'floor' => \NumberFormatter::ROUND_FLOOR,
        'down' => \NumberFormatter::ROUND_DOWN,
        'up' => \NumberFormatter::ROUND_UP,
        'halfeven' => \NumberFormatter::ROUND_HALFEVEN,
        'halfdown' => \NumberFormatter::ROUND_HALFDOWN,
        'halfup' => \NumberFormatter::ROUND_HALFUP,
    ];
    private const NUMBER_PADDING_ATTRIBUTES = [
        'before_prefix' => \NumberFormatter::PAD_BEFORE_PREFIX,
        'after_prefix' => \NumberFormatter::PAD_AFTER_PREFIX,
        'before_suffix' => \NumberFormatter::PAD_BEFORE_SUFFIX,
        'after_suffix' => \NumberFormatter::PAD_AFTER_SUFFIX,
    ];
    private const NUMBER_TEXT_ATTRIBUTES = [
        'positive_prefix' => \NumberFormatter::POSITIVE_PREFIX,
        'positive_suffix' => \NumberFormatter::POSITIVE_SUFFIX,
        'negative_prefix' => \NumberFormatter::NEGATIVE_PREFIX,
        'negative_suffix' => \NumberFormatter::NEGATIVE_SUFFIX,
        'padding_character' => \NumberFormatter::PADDING_CHARACTER,
        'currency_code' => \NumberFormatter::CURRENCY_CODE,
        'default_ruleset' => \NumberFormatter::DEFAULT_RULESET,
        'public_rulesets' => \NumberFormatter::PUBLIC_RULESETS,
    ];
    private const NUMBER_SYMBOLS = [
        'decimal_separator' => \NumberFormatter::DECIMAL_SEPARATOR_SYMBOL,
        'grouping_separator' => \NumberFormatter::GROUPING_SEPARATOR_SYMBOL,
        'pattern_separator' => \NumberFormatter::PATTERN_SEPARATOR_SYMBOL,
        'percent' => \NumberFormatter::PERCENT_SYMBOL,
        'zero_digit' => \NumberFormatter::ZERO_DIGIT_SYMBOL,
        'digit' => \NumberFormatter::DIGIT_SYMBOL,
        'minus_sign' => \NumberFormatter::MINUS_SIGN_SYMBOL,
        'plus_sign' => \NumberFormatter::PLUS_SIGN_SYMBOL,
        'currency' => \NumberFormatter::CURRENCY_SYMBOL,
        'intl_currency' => \NumberFormatter::INTL_CURRENCY_SYMBOL,
        'monetary_separator' => \NumberFormatter::MONETARY_SEPARATOR_SYMBOL,
        'exponential' => \NumberFormatter::EXPONENTIAL_SYMBOL,
        'permill' => \NumberFormatter::PERMILL_SYMBOL,
        'pad_escape' => \NumberFormatter::PAD_ESCAPE_SYMBOL,
        'infinity' => \NumberFormatter::INFINITY_SYMBOL,
        'nan' => \NumberFormatter::NAN_SYMBOL,
        'significant_digit' => \NumberFormatter::SIGNIFICANT_DIGIT_SYMBOL,
        'monetary_grouping_separator' => \NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL,
    ];

    private const MAX_CACHED_FORMATTERS = 100;
    private const MAX_CACHED_FORMATTER_HASH_LENGTH = 4096;

    private $dateFormatters = [];
    private $numberFormatters = [];
    private $listFormatters = [];
    /**
     * @var array<string, \IntlNumberRangeFormatter>
     */
    private array $numberRangeFormatters = [];
    /**
     * @var array<string, \Collator>
     */
    private array $collators = [];
    private $dateFormatterPrototype;
    private $numberFormatterPrototype;
    /**
     * @var array<string, string>
     */
    private array $prototypePatterns = [];
    /**
     * @var array<string, array{array<string, int|float|string>, array<string, string>, array<string, string>, string}>
     */
    private array $prototypeNumberSettings = [];

    public function __construct(?\IntlDateFormatter $dateFormatterPrototype = null, ?\NumberFormatter $numberFormatterPrototype = null)
    {
        $this->dateFormatterPrototype = $dateFormatterPrototype;
        $this->numberFormatterPrototype = $numberFormatterPrototype;
    }

    public function getFilters(): array
    {
        return [
            // internationalized names
            new TwigFilter('country_name', [$this, 'getCountryName']),
            new TwigFilter('currency_name', [$this, 'getCurrencyName']),
            new TwigFilter('currency_symbol', [$this, 'getCurrencySymbol']),
            new TwigFilter('language_name', [$this, 'getLanguageName']),
            new TwigFilter('locale_name', [$this, 'getLocaleName']),
            new TwigFilter('timezone_name', [$this, 'getTimezoneName']),

            // localized formatters
            new TwigFilter('format_currency', [$this, 'formatCurrency']),
            new TwigFilter('format_number', [$this, 'formatNumber']),
            new TwigFilter('format_*_number', [$this, 'formatNumberStyle']),
            new TwigFilter('format_number_range', [$this, 'formatNumberRange']),
            new TwigFilter('format_datetime', [$this, 'formatDateTime'], ['needs_environment' => true]),
            new TwigFilter('format_date', [$this, 'formatDate'], ['needs_environment' => true]),
            new TwigFilter('format_time', [$this, 'formatTime'], ['needs_environment' => true]),
            new TwigFilter('format_list', [$this, 'formatList']),
        ];
    }

    public function getFunctions(): array
    {
        return [
            // internationalized names
            new TwigFunction('country_timezones', [$this, 'getCountryTimezones']),
            new TwigFunction('language_names', [$this, 'getLanguageNames']),
            new TwigFunction('script_names', [$this, 'getScriptNames']),
            new TwigFunction('country_names', [$this, 'getCountryNames']),
            new TwigFunction('locale_names', [$this, 'getLocaleNames']),
            new TwigFunction('currency_names', [$this, 'getCurrencyNames']),
            new TwigFunction('timezone_names', [$this, 'getTimezoneNames']),

            // localized comparison
            new TwigFunction('collate', [$this, 'collate']),
        ];
    }

    public function getCountryName(?string $country, ?string $locale = null): string
    {
        if (null === $country) {
            return '';
        }

        try {
            return Countries::getName($country, $locale);
        } catch (MissingResourceException $exception) {
            return $country;
        }
    }

    public function getCurrencyName(?string $currency, ?string $locale = null): string
    {
        if (null === $currency) {
            return '';
        }

        try {
            return Currencies::getName($currency, $locale);
        } catch (MissingResourceException $exception) {
            return $currency;
        }
    }

    public function getCurrencySymbol(?string $currency, ?string $locale = null): string
    {
        if (null === $currency) {
            return '';
        }

        try {
            return Currencies::getSymbol($currency, $locale);
        } catch (MissingResourceException $exception) {
            return $currency;
        }
    }

    public function getLanguageName(?string $language, ?string $locale = null): string
    {
        if (null === $language) {
            return '';
        }

        try {
            return Languages::getName($language, $locale);
        } catch (MissingResourceException $exception) {
            return $language;
        }
    }

    public function getLocaleName(?string $data, ?string $locale = null): string
    {
        if (null === $data) {
            return '';
        }

        try {
            return Locales::getName($data, $locale);
        } catch (MissingResourceException $exception) {
            return $data;
        }
    }

    public function getTimezoneName(?string $timezone, ?string $locale = null): string
    {
        if (null === $timezone) {
            return '';
        }

        try {
            return Timezones::getName($timezone, $locale);
        } catch (MissingResourceException $exception) {
            return $timezone;
        }
    }

    public function getCountryTimezones(string $country): array
    {
        try {
            return Timezones::forCountryCode($country);
        } catch (MissingResourceException $exception) {
            return [];
        }
    }

    public function getLanguageNames(?string $locale = null): array
    {
        try {
            return Languages::getNames($locale);
        } catch (MissingResourceException $exception) {
            return [];
        }
    }

    public function getScriptNames(?string $locale = null): array
    {
        try {
            return Scripts::getNames($locale);
        } catch (MissingResourceException $exception) {
            return [];
        }
    }

    public function getCountryNames(?string $locale = null): array
    {
        try {
            return Countries::getNames($locale);
        } catch (MissingResourceException $exception) {
            return [];
        }
    }

    public function getLocaleNames(?string $locale = null): array
    {
        try {
            return Locales::getNames($locale);
        } catch (MissingResourceException $exception) {
            return [];
        }
    }

    public function getCurrencyNames(?string $locale = null): array
    {
        try {
            return Currencies::getNames($locale);
        } catch (MissingResourceException $exception) {
            return [];
        }
    }

    public function getTimezoneNames(?string $locale = null): array
    {
        try {
            return Timezones::getNames($locale);
        } catch (MissingResourceException $exception) {
            return [];
        }
    }

    public function formatCurrency($amount, string $currency, array $attrs = [], ?string $locale = null): string
    {
        $formatter = $this->createNumberFormatter($locale, 'currency', $attrs);

        if (false === $ret = $formatter->formatCurrency($amount ?? 0, $currency)) {
            throw new RuntimeError('Unable to format the given number as a currency.');
        }

        return $ret;
    }

    public function formatNumber($number, array $attrs = [], string $style = 'decimal', string $type = 'default', ?string $locale = null): string
    {
        if (!isset(self::NUMBER_TYPES[$type])) {
            throw new RuntimeError(\sprintf('The type "%s" does not exist, known types are: "%s".', $type, implode('", "', array_keys(self::NUMBER_TYPES))));
        }

        $formatter = $this->createNumberFormatter($locale, $style, $attrs);

        if (false === $ret = $formatter->format($number ?? 0, self::NUMBER_TYPES[$type])) {
            throw new RuntimeError('Unable to format the given number.');
        }

        return $ret;
    }

    public function formatNumberStyle(string $style, $number, array $attrs = [], string $type = 'default', ?string $locale = null): string
    {
        return $this->formatNumber($number, $attrs, $style, $type, $locale);
    }

    /**
     * @param string $skeleton The ICU number skeleton used for both numbers, like "currency/EUR" or "unit/kilometer"
     */
    public function formatNumberRange(int|float $start, int|float $end, string $skeleton = '', string $collapse = 'auto', string $identityFallback = 'single_value', ?string $locale = null): string
    {
        if (!class_exists('IntlNumberRangeFormatter')) {
            throw new RuntimeError('The "format_number_range" filter requires the "IntlNumberRangeFormatter" class, which is available since PHP 8.6.');
        }

        return $this->createNumberRangeFormatter($locale, $skeleton, $collapse, $identityFallback)->format($start, $end);
    }

    /**
     * @param \DateTimeInterface|string|null  $date     A date or null to use the current time
     * @param \DateTimeZone|string|false|null $timezone The target timezone, null to use the default, false to leave unchanged
     */
    public function formatDateTime(Environment $env, $date, ?string $dateFormat = null, ?string $timeFormat = null, string $pattern = '', $timezone = null, ?string $calendar = null, ?string $locale = null): string
    {
        $date = $env->getExtension(CoreExtension::class)->convertDate($date, $timezone);

        $formatterTimezone = $timezone;
        if (null === $formatterTimezone || false === $formatterTimezone) {
            $formatterTimezone = $date->getTimezone();
        } elseif (\is_string($formatterTimezone)) {
            $formatterTimezone = new \DateTimeZone($timezone);
        }
        $formatter = $this->createDateFormatter($locale, $dateFormat, $timeFormat, $pattern, self::toIcuTimezone($formatterTimezone, $date), $calendar);

        if (false === $ret = $formatter->format($date)) {
            throw new RuntimeError('Unable to format the given date.');
        }

        return $ret;
    }

    /**
     * @param \DateTimeInterface|string|null  $date     A date or null to use the current time
     * @param \DateTimeZone|string|false|null $timezone The target timezone, null to use the default, false to leave unchanged
     */
    public function formatDate(Environment $env, $date, ?string $dateFormat = null, string $pattern = '', $timezone = null, ?string $calendar = null, ?string $locale = null): string
    {
        return $this->formatDateTime($env, $date, $dateFormat, 'none', $pattern, $timezone, $calendar, $locale);
    }

    /**
     * @param \DateTimeInterface|string|null  $date     A date or null to use the current time
     * @param \DateTimeZone|string|false|null $timezone The target timezone, null to use the default, false to leave unchanged
     */
    public function formatTime(Environment $env, $date, ?string $timeFormat = null, string $pattern = '', $timezone = null, ?string $calendar = null, ?string $locale = null): string
    {
        return $this->formatDateTime($env, $date, 'none', $timeFormat, $pattern, $timezone, $calendar, $locale);
    }

    /**
     * @param array<string|\Stringable> $strings A list of items to be joined into a formatted list
     */
    public function formatList(array $strings, string $type = 'and', string $width = 'wide', ?string $locale = null): string
    {
        if (!class_exists('IntlListFormatter')) {
            throw new RuntimeError('The "format_list" filter requires the "IntlListFormatter" class, which is available since PHP 8.5.');
        }

        $formatter = $this->createListFormatter($locale, $type, $width);
        if (false === $ret = $formatter->format($strings)) {
            throw new RuntimeError(\sprintf('Unable to format the given list: %s', $formatter->getErrorMessage()));
        }

        return $ret;
    }

    public function collate(?string $a, ?string $b, ?string $locale = null): int
    {
        $collator = $this->createCollator($locale);

        if (false === $ret = $collator->compare($a ?? '', $b ?? '')) {
            throw new RuntimeError(\sprintf('Unable to compare the given strings: %s', $collator->getErrorMessage()));
        }

        return $ret;
    }

    /**
     * The abbreviations of ext/date, like "EDT" or "Z", are unknown to ICU, and some others, like "PST" or "BST",
     * stand for another time zone, with daylight saving time or another offset. The offset of the date is used then.
     */
    private static function toIcuTimezone(\DateTimeZone $timezone, \DateTimeInterface $date): \DateTimeZone
    {
        $name = $timezone->getName();
        if (false !== $timezone->getLocation() || '+' === $name[0] || '-' === $name[0]) {
            return $timezone;
        }

        $icuTimezone = \IntlTimeZone::createTimeZone($name);
        if ($icuTimezone && 'Etc/Unknown' !== $icuTimezone->getID() && $icuTimezone->getOffset($date->getTimestamp() * 1000, false, $rawOffset, $dstOffset) && $date->getOffset() * 1000 === $rawOffset + $dstOffset) {
            return $timezone;
        }

        return new \DateTimeZone($date->format('P'));
    }

    private function createDateFormatter(?string $locale, ?string $dateFormat, ?string $timeFormat, string $pattern, ?\DateTimeZone $timezone, ?string $calendar): \IntlDateFormatter
    {
        $dateFormats = self::availableDateFormats();

        if (null !== $dateFormat && !isset($dateFormats[$dateFormat])) {
            throw new RuntimeError(\sprintf('The date format "%s" does not exist, known formats are: "%s".', $dateFormat, implode('", "', array_keys($dateFormats))));
        }

        if (null !== $timeFormat && !isset(self::TIME_FORMATS[$timeFormat])) {
            throw new RuntimeError(\sprintf('The time format "%s" does not exist, known formats are: "%s".', $timeFormat, implode('", "', array_keys(self::TIME_FORMATS))));
        }

        if (null === $locale && $this->dateFormatterPrototype) {
            $locale = $this->prototypeLocale();
        }
        if (null === $locale || '' === $locale) {
            $locale = \Locale::getDefault();
        }

        // A prototype already holds an ICU pattern. Only filter arguments can be skeletons.
        $isSkeleton = str_starts_with($pattern, '::');
        $calendar = null === $calendar ? null : ('gregorian' === $calendar ? \IntlDateFormatter::GREGORIAN : \IntlDateFormatter::TRADITIONAL);

        $dateFormatValue = null === $dateFormat ? null : $dateFormats[$dateFormat];
        $timeFormatValue = null === $timeFormat ? null : self::TIME_FORMATS[$timeFormat];

        if ($this->dateFormatterPrototype) {
            if (null === $dateFormatValue && false !== $prototypeDateFormat = $this->dateFormatterPrototype->getDateType()) {
                $dateFormatValue = $prototypeDateFormat;
            }
            if (null === $timeFormatValue && false !== $prototypeTimeFormat = $this->dateFormatterPrototype->getTimeType()) {
                $timeFormatValue = $prototypeTimeFormat;
            }
            $timezone = $timezone ?: $this->dateFormatterPrototype->getTimeZone()->toDateTimeZone();
            if (null === $calendar) {
                $calendar = $this->dateFormatterPrototype->getCalendar();
                if (false === $calendar) {
                    $calendar = $this->dateFormatterPrototype->getCalendarObject();
                }
            }
            // fall back to the prototype's pattern only when nothing else was given, else it would override the explicit date/time formats;
            // a pattern describes a full datetime rendering, so it cannot be honored by format_date/format_time, which pass 'none' for the other part
            if ('' === $pattern && null === $dateFormat && null === $timeFormat) {
                $pattern = $this->prototypePattern();
            }
        }

        $dateFormatValue ??= \IntlDateFormatter::MEDIUM;
        $timeFormatValue ??= \IntlDateFormatter::MEDIUM;
        if (null === $calendar || false === $calendar) {
            $calendar = \IntlDateFormatter::GREGORIAN;
        }

        $hash = null;
        if (!$calendar instanceof \IntlCalendar) {
            $timezoneName = $timezone ? $timezone->getName() : '(none)';
            $hash = $locale.'|'.$dateFormatValue.'|'.$timeFormatValue.'|'.$timezoneName.'|'.$calendar.'|'.$pattern;
            if ($isSkeleton) {
                // keep skeletons apart from a prototype pattern that happens to start with "::" (locales never contain "\0")
                $hash = "\0".$hash;
            }
            if (isset($this->dateFormatters[$hash])) {
                return $this->dateFormatters[$hash];
            }
        }

        if ($isSkeleton) {
            $skeleton = substr($pattern, 2);
            if ('' === $skeleton) {
                throw new RuntimeError('The ICU date skeleton must not be empty.');
            }
            // the skeleton gives the fields to display, and ICU ignores the pattern of a relative formatter
            $dateFormatValue = $timeFormatValue = \IntlDateFormatter::NONE;
            // skeletons are resolved per calendar (the Japanese calendar adds the era for instance), so use the formatter's one
            $calendarType = (new \IntlDateFormatter($locale, $dateFormatValue, $timeFormatValue, $timezone, $calendar))->getCalendarObject()->getType();
            try {
                $resolved = (new \IntlDatePatternGenerator(self::localeWithCalendar($locale, $calendarType)))->getBestPattern($skeleton);
            } catch (\IntlException $e) {
                throw new RuntimeError(\sprintf('Unable to resolve the ICU date skeleton "%s".', $skeleton), previous: $e);
            }
            if (false === $resolved || '' === $resolved) {
                throw new RuntimeError(\sprintf('Unable to resolve the ICU date skeleton "%s".', $skeleton));
            }
            $pattern = $resolved;
        }

        $formatter = new \IntlDateFormatter($locale, $dateFormatValue, $timeFormatValue, $timezone, $calendar, $pattern);
        if (null !== $hash && \strlen($hash) <= self::MAX_CACHED_FORMATTER_HASH_LENGTH) {
            if (\count($this->dateFormatters) >= self::MAX_CACHED_FORMATTERS) {
                array_shift($this->dateFormatters);
            }
            $this->dateFormatters[$hash] = $formatter;
        }

        return $formatter;
    }

    private static function localeWithCalendar(string $locale, string $calendarType): string
    {
        $keywords = \Locale::getKeywords($locale) ?: [];
        $keywords['calendar'] = $calendarType;

        return strtok($locale, '@').'@'.implode(';', array_map(static fn ($key, $value) => $key.'='.$value, array_keys($keywords), $keywords));
    }

    /**
     * ICU reports "root" for a prototype with no date and no time style, whatever its pattern, and rejects
     * it as an input locale, so the configured locale is recovered from the calendar ICU opened for it.
     */
    private function prototypeLocale(): ?string
    {
        $locale = $this->dateFormatterPrototype->getLocale();
        if (\is_string($locale) && '' !== $locale && 'root' !== $locale) {
            return $locale;
        }

        $calendar = $this->dateFormatterPrototype->getCalendarObject();
        $locale = $calendar ? $calendar->getLocale(\Locale::VALID_LOCALE) : false;

        return \is_string($locale) && '' !== $locale && 'root' !== $locale ? $locale : null;
    }

    /**
     * ICU derives a pattern from the locale and the date/time types when none was configured;
     * a pattern configured to the very value ICU derives is indistinguishable from a derived one.
     */
    private function prototypePattern(): string
    {
        $pattern = $this->dateFormatterPrototype->getPattern();
        if (!\is_string($pattern) || '' === $pattern) {
            return '';
        }

        return $this->prototypePatterns[$pattern] ??= $pattern === $this->derivedPrototypePattern() ? '' : $pattern;
    }

    private function derivedPrototypePattern(): ?string
    {
        $dateType = $this->dateFormatterPrototype->getDateType();
        $timeType = $this->dateFormatterPrototype->getTimeType();
        if (false === $dateType || false === $timeType) {
            return null;
        }

        $locale = $this->prototypeLocale() ?: \Locale::getDefault();
        $calendar = $this->dateFormatterPrototype->getCalendarObject();
        // ICU derives the pattern from the calendar keyword it adds to the locale, which it does not do for a calendar object
        if ($calendar && \is_int($this->dateFormatterPrototype->getCalendar())) {
            $locale .= '@calendar='.$calendar->getType();
        }

        $pattern = (new \IntlDateFormatter($locale, $dateType, $timeType))->getPattern();

        return \is_string($pattern) ? $pattern : null;
    }

    private function createNumberFormatter(?string $locale, string $style, array $attrs = []): \NumberFormatter
    {
        if (!isset(self::NUMBER_STYLES[$style])) {
            throw new RuntimeError(\sprintf('The style "%s" does not exist, known styles are: "%s".', $style, implode('", "', array_keys(self::NUMBER_STYLES))));
        }

        // textAttrs and symbols can only be set on the prototype as there is probably no
        // use case for setting it on each call.
        $textAttrs = [];
        $symbols = [];
        ksort($attrs);
        if ($this->numberFormatterPrototype) {
            [$prototypeAttrs, $textAttrs, $symbols, $prototypeStyle] = $this->prototypeNumberSettings();
            if ($style !== $prototypeStyle) {
                $textAttrs = array_diff_key($textAttrs, array_flip(['positive_prefix', 'positive_suffix', 'negative_prefix', 'negative_suffix']));
            }
            // the attributes of the call are set last as some of them change the others, like "fraction_digit" and "min_fraction_digit"
            $attrs = array_diff_key($prototypeAttrs, $attrs) + $attrs;

            $locale ??= $this->numberPrototypeLocale();
        }

        if (null === $locale || '' === $locale) {
            $locale = \Locale::getDefault();
        }

        $hash = $locale.'|'.$style.'|'.json_encode($attrs).'|'.json_encode($textAttrs).'|'.json_encode($symbols);

        if (\strlen($hash) > self::MAX_CACHED_FORMATTER_HASH_LENGTH) {
            $formatter = new \NumberFormatter($locale, self::NUMBER_STYLES[$style]);
        } elseif (!$formatter = $this->numberFormatters[$hash] ?? null) {
            if (\count($this->numberFormatters) >= self::MAX_CACHED_FORMATTERS) {
                array_shift($this->numberFormatters);
            }
            $formatter = $this->numberFormatters[$hash] = new \NumberFormatter($locale, self::NUMBER_STYLES[$style]);
        }

        foreach ($attrs as $name => $value) {
            if (!isset(self::NUMBER_ATTRIBUTES[$name])) {
                throw new RuntimeError(\sprintf('The number formatter attribute "%s" does not exist, known attributes are: "%s".', $name, implode('", "', array_keys(self::NUMBER_ATTRIBUTES))));
            }

            if ('rounding_mode' === $name) {
                if (!isset(self::NUMBER_ROUNDING_ATTRIBUTES[$value])) {
                    throw new RuntimeError(\sprintf('The number formatter rounding mode "%s" does not exist, known modes are: "%s".', $value, implode('", "', array_keys(self::NUMBER_ROUNDING_ATTRIBUTES))));
                }

                $value = self::NUMBER_ROUNDING_ATTRIBUTES[$value];
            } elseif ('padding_position' === $name) {
                if (!isset(self::NUMBER_PADDING_ATTRIBUTES[$value])) {
                    throw new RuntimeError(\sprintf('The number formatter padding position "%s" does not exist, known positions are: "%s".', $value, implode('", "', array_keys(self::NUMBER_PADDING_ATTRIBUTES))));
                }

                $value = self::NUMBER_PADDING_ATTRIBUTES[$value];
            }

            $formatter->setAttribute(self::NUMBER_ATTRIBUTES[$name], $value);
        }

        foreach ($textAttrs as $name => $value) {
            $formatter->setTextAttribute(self::NUMBER_TEXT_ATTRIBUTES[$name], $value);
        }

        foreach ($symbols as $name => $value) {
            $formatter->setSymbol(self::NUMBER_SYMBOLS[$name], $value);
        }

        return $formatter;
    }

    /**
     * ICU reports "root" for a prototype created with a pattern, and rejects it as an input locale.
     */
    private function numberPrototypeLocale(): ?string
    {
        $locale = $this->numberFormatterPrototype->getLocale(\Locale::VALID_LOCALE);

        return \is_string($locale) && '' !== $locale && 'root' !== $locale ? $locale : null;
    }

    /**
     * Returns the attributes, text attributes, and symbols configured on the prototype, and its style.
     *
     * The configured settings are the ones that differ from a formatter of the same locale and style; the other ones
     * are derived by ICU and must not be used for another locale or style. As a formatter does not expose its style,
     * a prototype with a currency code is a currency formatter, and any other one a decimal formatter.
     *
     * @return array{array<string, int|float|string>, array<string, string>, array<string, string>, string}
     */
    private function prototypeNumberSettings(): array
    {
        $locale = $this->numberPrototypeLocale() ?? \Locale::getDefault();
        if (isset($this->prototypeNumberSettings[$locale])) {
            return $this->prototypeNumberSettings[$locale];
        }

        $settings = $this->readNumberSettings($this->numberFormatterPrototype);
        $style = 'decimal';
        $reference = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
        $currency = $settings[1]['currency_code'] ?? null;
        if (\is_string($currency) && $currency !== $reference->getTextAttribute(\NumberFormatter::CURRENCY_CODE)) {
            $style = 'currency';
            $reference = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
            $reference->setTextAttribute(\NumberFormatter::CURRENCY_CODE, $currency);
        }
        $configured = array_map('array_diff_assoc', $settings, $this->readNumberSettings($reference));

        // the rule-based styles ignore the number of fraction digits without a rounding mode
        if (isset($configured[0]['max_fraction_digit'], $settings[0]['rounding_mode'])) {
            $configured[0]['rounding_mode'] = $settings[0]['rounding_mode'];
        }

        return $this->prototypeNumberSettings[$locale] = [...$configured, $style];
    }

    /**
     * @return array{array<string, int|float|string>, array<string, string>, array<string, string>}
     */
    private function readNumberSettings(\NumberFormatter $formatter): array
    {
        $attrs = [];
        foreach (self::NUMBER_ATTRIBUTES as $name => $const) {
            // these aliases read the minimum but set both bounds, so the bounds are read instead
            if ('integer_digit' === $name || 'fraction_digit' === $name) {
                continue;
            }

            $value = $formatter->getAttribute($const);
            if ('rounding_mode' === $name) {
                $value = array_search($value, self::NUMBER_ROUNDING_ATTRIBUTES, true);
            } elseif ('padding_position' === $name) {
                $value = array_search($value, self::NUMBER_PADDING_ATTRIBUTES, true);
            }
            // rule-based formatters don't support all the attributes
            if (false !== $value) {
                $attrs[$name] = $value;
            }
        }

        $textAttrs = array_filter(array_map($formatter->getTextAttribute(...), self::NUMBER_TEXT_ATTRIBUTES), 'is_string');
        $symbols = array_filter(array_map($formatter->getSymbol(...), self::NUMBER_SYMBOLS), 'is_string');

        return [$attrs, $textAttrs, $symbols];
    }

    private function createNumberRangeFormatter(?string $locale, string $skeleton, string $collapse, string $identityFallback): \IntlNumberRangeFormatter
    {
        $collapses = self::availableRangeCollapses();

        if (!isset($collapses[$collapse])) {
            throw new RuntimeError(\sprintf('The range collapse "%s" does not exist, known collapses are: "%s".', $collapse, implode('", "', array_keys($collapses))));
        }

        $identityFallbacks = self::availableRangeIdentityFallbacks();

        if (!isset($identityFallbacks[$identityFallback])) {
            throw new RuntimeError(\sprintf('The range identity fallback "%s" does not exist, known identity fallbacks are: "%s".', $identityFallback, implode('", "', array_keys($identityFallbacks))));
        }

        if (null === $locale && $this->numberFormatterPrototype) {
            $locale = $this->numberPrototypeLocale();
        }

        if (null === $locale || '' === $locale) {
            $locale = \Locale::getDefault();
        }

        $hash = $locale.'|'.$collapse.'|'.$identityFallback.'|'.$skeleton;

        if (isset($this->numberRangeFormatters[$hash])) {
            return $this->numberRangeFormatters[$hash];
        }

        try {
            $formatter = \IntlNumberRangeFormatter::createFromSkeleton($skeleton, $locale, $collapses[$collapse], $identityFallbacks[$identityFallback]);
        } catch (\IntlException $e) {
            throw new RuntimeError(\sprintf('The number skeleton "%s" is not valid.', $skeleton), previous: $e);
        }

        if (\strlen($hash) > self::MAX_CACHED_FORMATTER_HASH_LENGTH) {
            return $formatter;
        }

        if (\count($this->numberRangeFormatters) >= self::MAX_CACHED_FORMATTERS) {
            array_shift($this->numberRangeFormatters);
        }

        return $this->numberRangeFormatters[$hash] = $formatter;
    }

    private function createListFormatter(?string $locale, string $type, string $width): \IntlListFormatter
    {
        $listTypes = self::availableListTypes();

        if (!isset($listTypes[$type])) {
            throw new RuntimeError(\sprintf('The list type "%s" does not exist, known types are: "%s".', $type, implode('", "', array_keys($listTypes))));
        }

        $listWidths = self::availableListWidths();

        if (!isset($listWidths[$width])) {
            throw new RuntimeError(\sprintf('The list width "%s" does not exist, known widths are: "%s".', $width, implode('", "', array_keys($listWidths))));
        }

        if (null === $locale || '' === $locale) {
            $locale = \Locale::getDefault();
        }

        $listTypeValue = $listTypes[$type];
        $listWidthValue = $listWidths[$width];

        $hash = $locale.'|'.$listTypeValue.'|'.$listWidthValue;

        if (!isset($this->listFormatters[$hash])) {
            if (\count($this->listFormatters) >= self::MAX_CACHED_FORMATTERS) {
                array_shift($this->listFormatters);
            }
            $this->listFormatters[$hash] = new \IntlListFormatter($locale, $listTypeValue, $listWidthValue);
        }

        return $this->listFormatters[$hash];
    }

    private function createCollator(?string $locale): \Collator
    {
        if (null === $locale || '' === $locale) {
            $locale = \Locale::getDefault();
        }

        if (!isset($this->collators[$locale])) {
            if (\count($this->collators) >= self::MAX_CACHED_FORMATTERS) {
                array_shift($this->collators);
            }

            $this->collators[$locale] = new \Collator($locale);
        }

        return $this->collators[$locale];
    }
}
