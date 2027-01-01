<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Extra\Intl\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\CoreExtension;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\ArrayLoader;

class IntlExtensionTest extends TestCase
{
    public function testFormatterWithoutProto(): void
    {
        $ext = new IntlExtension();
        $env = new Environment(new ArrayLoader());

        $this->assertSame('12.346', $ext->formatNumber('12.3456'));
        $this->assertStringStartsWith(
            'Feb 20, 2020, 1:37:00',
            $ext->formatDateTime($env, new \DateTime('2020-02-20T13:37:00+00:00'))
        );
    }

    public function testFormatterWithoutProtoFallsBackToCoreExtensionTimezone(): void
    {
        $ext = new IntlExtension();
        $env = new Environment(new ArrayLoader());
        // EET is always +2 without changes for daylight saving time
        // so it has a fixed difference to UTC
        $env->getExtension(CoreExtension::class)->setTimezone('EET');

        $this->assertStringStartsWith(
            'Feb 20, 2020, 3:37:00',
            $ext->formatDateTime($env, new \DateTime('2020-02-20T13:37:00+00:00', new \DateTimeZone('UTC')))
        );
    }

    public function testFormatterWithoutProtoSkipTimezoneConverter(): void
    {
        $ext = new IntlExtension();
        $env = new Environment(new ArrayLoader());
        // EET is always +2 without changes for daylight saving time
        // so it has a fixed difference to UTC
        $env->getExtension(CoreExtension::class)->setTimezone('EET');

        $this->assertStringStartsWith(
            'Feb 20, 2020, 1:37:00',
            $ext->formatDateTime($env, new \DateTime('2020-02-20T13:37:00+00:00', new \DateTimeZone('UTC')), 'medium', 'medium', '', false)
        );
    }

    public function testFormatterProto(): void
    {
        $dateFormatterProto = new \IntlDateFormatter('fr', \IntlDateFormatter::FULL, \IntlDateFormatter::FULL, new \DateTimeZone('Europe/Paris'));
        $numberFormatterProto = new \NumberFormatter('fr', \NumberFormatter::DECIMAL);
        $numberFormatterProto->setTextAttribute(\NumberFormatter::POSITIVE_PREFIX, '++');
        $numberFormatterProto->setAttribute(\NumberFormatter::FRACTION_DIGITS, 1);
        $ext = new IntlExtension($dateFormatterProto, $numberFormatterProto);
        $env = new Environment(new ArrayLoader());

        $this->assertSame('++12,3', $ext->formatNumber('12.3456'));
        $this->assertContains(
            $ext->formatDateTime($env, new \DateTime('2020-02-20T13:37:00+00:00', new \DateTimeZone('Europe/Paris'))),
            [
                'jeudi 20 février 2020 à 13:37:00 heure normale d’Europe centrale', // codespell:ignore normale
                'jeudi 20 février 2020 à 13:37:00 temps universel coordonné',
            ]
        );
    }

    public function testFormatterOverridenProto(): void
    {
        $dateFormatterProto = new \IntlDateFormatter('fr', \IntlDateFormatter::FULL, \IntlDateFormatter::FULL, new \DateTimeZone('Europe/Paris'));
        $numberFormatterProto = new \NumberFormatter('fr', \NumberFormatter::DECIMAL);
        $numberFormatterProto->setTextAttribute(\NumberFormatter::POSITIVE_PREFIX, '++');
        $numberFormatterProto->setAttribute(\NumberFormatter::FRACTION_DIGITS, 1);
        $ext = new IntlExtension($dateFormatterProto, $numberFormatterProto);
        $env = new Environment(new ArrayLoader());

        $this->assertSame(
            'twelve point three',
            $ext->formatNumber('12.3456', [], 'spellout', 'default', 'en_US')
        );
        $this->assertSame(
            '2020-02-20 13:37:00',
            $ext->formatDateTime($env, new \DateTime('2020-02-20T13:37:00+00:00'), 'short', 'short', 'yyyy-MM-dd HH:mm:ss', 'UTC', 'gregorian', 'en_US')
        );
    }

    public function testFormatterProtoDoesNotOverrideExplicitFormats(): void
    {
        $dateFormatterProto = new \IntlDateFormatter('nl_NL', \IntlDateFormatter::MEDIUM, \IntlDateFormatter::MEDIUM, new \DateTimeZone('Europe/Amsterdam'));
        $ext = new IntlExtension($dateFormatterProto);
        $env = new Environment(new ArrayLoader());
        $date = new \DateTime('2020-02-20T22:22:00+00:00', new \DateTimeZone('UTC'));

        $this->assertSame('20 feb 2020', $ext->formatDate($env, $date));
        $this->assertSame('22:22:00', $ext->formatTime($env, $date));
        $this->assertSame('donderdag 20 februari 2020', $ext->formatDateTime($env, $date, 'full', 'none'));
    }

    public function testFormatterCalendarPrecedence(): void
    {
        $env = new Environment(new ArrayLoader());
        $date = new \DateTime('2020-02-20T00:00:00+00:00');
        $gregorianProto = new \IntlDateFormatter('th_TH', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN);
        $traditionalProto = new \IntlDateFormatter('th_TH', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::TRADITIONAL);
        $hebrewProto = new \IntlDateFormatter('en_US', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlCalendar::createInstance('UTC', 'en_US@calendar=hebrew'));
        $failedCalendarProto = new class('th_TH', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC') extends \IntlDateFormatter {
            public function getCalendar(): int|false
            {
                return false;
            }

            public function getCalendarObject(): \IntlCalendar|false|null
            {
                return false;
            }
        };

        $this->assertSame('2563', (new IntlExtension($gregorianProto))->formatDate($env, $date, pattern: 'yyyy', timezone: 'UTC', calendar: 'traditional', locale: 'th_TH'));
        $this->assertSame('2020', (new IntlExtension($traditionalProto))->formatDate($env, $date, pattern: 'yyyy', timezone: 'UTC', calendar: 'gregorian', locale: 'th_TH'));
        $this->assertSame('2563', (new IntlExtension($traditionalProto))->formatDate($env, $date, pattern: 'yyyy', timezone: 'UTC', locale: 'th_TH'));
        $this->assertSame('5780', (new IntlExtension($hebrewProto))->formatDate($env, $date, pattern: 'yyyy', timezone: 'UTC', locale: 'en_US'));
        $this->assertSame('2020', (new IntlExtension($failedCalendarProto))->formatDate($env, $date, pattern: 'yyyy', timezone: 'UTC', locale: 'th_TH'));
        $this->assertSame('2020', (new IntlExtension())->formatDate($env, $date, pattern: 'yyyy', timezone: 'UTC', locale: 'th_TH'));
    }

    public function testFormatterObjectCalendarChangesAreApplied(): void
    {
        $env = new Environment(new ArrayLoader());
        $date = new \DateTime('2021-01-01T00:00:00+00:00');
        $calendar = \IntlCalendar::createInstance('UTC', 'en_US@calendar=gregorian');
        $calendar->setFirstDayOfWeek(\IntlCalendar::DOW_MONDAY);
        $calendar->setMinimalDaysInFirstWeek(4);
        $proto = new \IntlDateFormatter('en_US', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', $calendar);
        $ext = new IntlExtension($proto);

        $this->assertSame('2020-53', $ext->formatDate($env, $date, pattern: 'Y-ww', timezone: 'UTC', locale: 'en_US'));

        $calendar = \IntlCalendar::createInstance('UTC', 'en_US@calendar=gregorian');
        $calendar->setFirstDayOfWeek(\IntlCalendar::DOW_SUNDAY);
        $calendar->setMinimalDaysInFirstWeek(1);
        $proto->setCalendar($calendar);

        $this->assertSame('2021-01', $ext->formatDate($env, $date, pattern: 'Y-ww', timezone: 'UTC', locale: 'en_US'));
    }

    #[DataProvider('provideTimezoneAbbreviations')]
    public function testFormatterWithTimezoneAbbreviation(string $expected, string $date, string|false $timezone): void
    {
        $env = new Environment(new ArrayLoader());
        $ext = new IntlExtension();

        $this->assertSame($expected, $ext->formatDateTime($env, new \DateTimeImmutable($date, new \DateTimeZone('UTC')), pattern: 'yyyy-MM-dd HH:mm xxx', timezone: $timezone, locale: 'en_US'));
    }

    public function testFormatterWithTimezoneAbbreviationAsDefaultTimezone(): void
    {
        $env = new Environment(new ArrayLoader());
        $env->getExtension(CoreExtension::class)->setTimezone('EDT');
        $ext = new IntlExtension();

        $this->assertSame('2020-07-01 12:00 -04:00', $ext->formatDateTime($env, new \DateTimeImmutable('2020-07-01 16:00:00', new \DateTimeZone('UTC')), pattern: 'yyyy-MM-dd HH:mm xxx', locale: 'en_US'));
    }

    public static function provideTimezoneAbbreviations(): iterable
    {
        // unknown to ICU
        yield 'EDT' => ['2020-07-01 12:00 -04:00', '2020-07-01 12:00:00 EDT', false];
        yield 'CEST' => ['2020-07-01 12:00 +02:00', '2020-07-01 12:00:00 CEST', false];
        yield 'Z' => ['2020-07-01 12:00 +00:00', '2020-07-01T12:00:00Z', false];
        yield 'EDT as a timezone argument' => ['2020-07-01 12:00 -04:00', '2020-07-01 16:00:00', 'EDT'];
        // known to ICU, with another meaning
        yield 'PST' => ['2020-07-01 12:00 -08:00', '2020-07-01 12:00:00 PST', false];
        yield 'BST' => ['2020-07-01 12:00 +01:00', '2020-07-01 12:00:00 BST', false];
        yield 'IST' => ['2020-07-01 12:00 +02:00', '2020-07-01 12:00:00 IST', false];
        yield 'CET in summer' => ['2020-07-01 12:00 +01:00', '2020-07-01 12:00:00 CET', false];
        // known to ICU, with the same meaning
        yield 'IANA summer' => ['2020-07-01 09:00 -07:00', '2020-07-01 16:00:00', 'America/Los_Angeles'];
        yield 'IANA winter' => ['2020-01-01 08:00 -08:00', '2020-01-01 16:00:00', 'America/Los_Angeles'];
        yield 'explicit offset' => ['2020-07-01 21:45 +05:45', '2020-07-01 16:00:00', '+05:45'];
        yield 'EST' => ['2020-07-01 12:00 -05:00', '2020-07-01 12:00:00 EST', false];
    }

    #[DataProvider('provideTimezoneAbbreviationNames')]
    public function testFormatterWithTimezoneAbbreviationKeepsTheIcuNameWhenTheOffsetMatches(string $expected, string $date): void
    {
        $env = new Environment(new ArrayLoader());
        $ext = new IntlExtension();

        $this->assertSame($expected, $ext->formatDateTime($env, new \DateTimeImmutable($date), pattern: 'HH:mm z', timezone: false, locale: 'en_US'));
    }

    public static function provideTimezoneAbbreviationNames(): iterable
    {
        yield 'EST' => ['12:00 EST', '2020-07-01 12:00:00 EST'];
        yield 'PST in winter' => ['12:00 PST', '2020-01-01 12:00:00 PST'];
        yield 'PST in summer' => ['12:00 GMT-8', '2020-07-01 12:00:00 PST'];
        yield 'EDT' => ['12:00 GMT-4', '2020-07-01 12:00:00 EDT'];
    }

    public function testFormatterProtoFormatFailuresFallBackToMedium(): void
    {
        $env = new Environment(new ArrayLoader());
        $date = new \DateTime('2020-02-20T00:00:00+00:00');
        $proto = new class('en_US', \IntlDateFormatter::FULL, \IntlDateFormatter::FULL, 'UTC') extends \IntlDateFormatter {
            public function getDateType(): int|false
            {
                return false;
            }

            public function getTimeType(): int|false
            {
                return false;
            }
        };
        $ext = new IntlExtension($proto);
        $expectedDate = (new \IntlDateFormatter('en_US', \IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN))->format($date);
        $expectedTime = (new \IntlDateFormatter('en_US', \IntlDateFormatter::NONE, \IntlDateFormatter::MEDIUM, 'UTC', \IntlDateFormatter::GREGORIAN))->format($date);

        $this->assertSame($expectedDate, $ext->formatDate($env, $date, timezone: 'UTC', locale: 'en_US'));
        $this->assertSame($expectedTime, $ext->formatTime($env, $date, timezone: 'UTC', locale: 'en_US'));
    }

    public function testFormatterProtoWithCustomPatternIsUsedByDefault(): void
    {
        $dateFormatterProto = new \IntlDateFormatter('nl_NL', \IntlDateFormatter::MEDIUM, \IntlDateFormatter::MEDIUM, new \DateTimeZone('Europe/Amsterdam'), \IntlDateFormatter::GREGORIAN, 'yyyy-MM-dd');
        $ext = new IntlExtension($dateFormatterProto);
        $env = new Environment(new ArrayLoader());
        $date = new \DateTime('2020-02-20T22:22:00+00:00', new \DateTimeZone('UTC'));

        $this->assertSame('2020-02-20', $ext->formatDateTime($env, $date));
        $this->assertSame('20 feb 2020', $ext->formatDate($env, $date, 'medium'));
        // the prototype pattern describes a full datetime rendering, so format_date/format_time ignore it
        $this->assertSame('20 feb 2020', $ext->formatDate($env, $date));
        $this->assertSame('22:22:00', $ext->formatTime($env, $date));
    }

    public function testFormatterProtoPatternDoesNotOverrideAnExplicitLocale(): void
    {
        $env = new Environment(new ArrayLoader());
        $date = new \DateTime('2019-08-07T23:39:12+00:00');

        // this prototype has no configured pattern, but ICU still reports one
        $derivedProto = new \IntlDateFormatter('fr_FR', \IntlDateFormatter::LONG, \IntlDateFormatter::SHORT, 'UTC', \IntlDateFormatter::GREGORIAN);
        $expected = (new \IntlDateFormatter('en_US', \IntlDateFormatter::LONG, \IntlDateFormatter::SHORT, 'UTC', \IntlDateFormatter::GREGORIAN))->format($date);

        $this->assertSame($expected, (new IntlExtension($derivedProto))->formatDateTime($env, $date, timezone: 'UTC', locale: 'en_US'));

        $patternProto = new \IntlDateFormatter('fr_FR', \IntlDateFormatter::LONG, \IntlDateFormatter::SHORT, 'UTC', \IntlDateFormatter::GREGORIAN, 'yyyy-MM-dd');

        $this->assertSame('2019-08-07', (new IntlExtension($patternProto))->formatDateTime($env, $date, timezone: 'UTC', locale: 'en_US'));

        // ICU derives the pattern from the calendar of the prototype as well
        $calendarProto = new \IntlDateFormatter('ja_JP@calendar=japanese', \IntlDateFormatter::LONG, \IntlDateFormatter::SHORT, 'UTC', \IntlDateFormatter::TRADITIONAL);

        $this->assertSame($expected, (new IntlExtension($calendarProto))->formatDateTime($env, $date, timezone: 'UTC', locale: 'en_US'));
    }

    public function testFormatterProtoWithoutDateAndTimeStylesKeepsItsLocale(): void
    {
        $env = new Environment(new ArrayLoader());
        $date = new \DateTime('2019-08-07T23:39:12+00:00');
        // ICU reports the "root" locale for a prototype with no date and no time style, and rejects it as an input locale
        $proto = new \IntlDateFormatter('fr_FR', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, 'yyyy-MM-dd');

        $this->assertSame('2019-08-07', (new IntlExtension($proto))->formatDateTime($env, $date, timezone: 'UTC'));

        $localeDependentProto = new \IntlDateFormatter('fr_FR', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, 'EEEE d MMMM y');
        $default = \Locale::getDefault();
        \Locale::setDefault('en_US');

        try {
            $this->assertSame('mercredi 7 août 2019', (new IntlExtension($localeDependentProto))->formatDateTime($env, $date, timezone: 'UTC'));
        } finally {
            \Locale::setDefault($default);
        }
    }

    /**
     * @dataProvider getNumberFormatterStyles
     */
    #[DataProvider('getNumberFormatterStyles')]
    public function testNumberFormatterProtoStyleAndLocaleAreNotInherited(int $style): void
    {
        $proto = new \NumberFormatter('en_US', $style);
        $ext = new IntlExtension(null, $proto);

        $this->assertSame('1,234.567', $ext->formatNumber(1234.567));
        $this->assertSame('26%', $ext->formatNumber(0.256, [], 'percent'));
        $this->assertSame('€1,234.50', $ext->formatCurrency(1234.5, 'EUR'));
        $this->assertSame('¥5', $ext->formatCurrency(5, 'JPY'));
        $this->assertSame("5,00\u{A0}€", $ext->formatCurrency(5, 'EUR', [], 'de_DE'));
        $this->assertSame('1.234,567', $ext->formatNumber(1234.567, [], 'decimal', 'default', 'de'));
    }

    public static function getNumberFormatterStyles(): iterable
    {
        yield 'decimal' => [\NumberFormatter::DECIMAL];
        yield 'currency' => [\NumberFormatter::CURRENCY];
    }

    public function testNumberFormatterProtoSettingsAreUsedForAllStylesAndLocales(): void
    {
        $proto = new \NumberFormatter('en_US', \NumberFormatter::DECIMAL);
        $proto->setAttribute(\NumberFormatter::FRACTION_DIGITS, 1);
        $proto->setAttribute(\NumberFormatter::ROUNDING_MODE, \NumberFormatter::ROUND_DOWN);
        $proto->setSymbol(\NumberFormatter::GROUPING_SEPARATOR_SYMBOL, "'");
        $ext = new IntlExtension(null, $proto);

        $this->assertSame("1'234.5", $ext->formatNumber(1234.56));
        $this->assertSame('25.6%', $ext->formatNumber(0.2569, [], 'percent'));
        $this->assertSame('€1,234.5', $ext->formatCurrency(1234.56, 'EUR'));
        $this->assertSame("1'234,5", $ext->formatNumber(1234.56, [], 'decimal', 'default', 'de'));
    }

    public function testNumberFormatterProtoMinimumDigitsKeepTheMaximum(): void
    {
        $proto = new \NumberFormatter('en_US', \NumberFormatter::DECIMAL);
        $proto->setAttribute(\NumberFormatter::MIN_INTEGER_DIGITS, 2);
        $proto->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 2);
        $ext = new IntlExtension(null, $proto);

        $this->assertSame('07.50', $ext->formatNumber(7.5));
        $this->assertSame('123.456', $ext->formatNumber(123.456));
    }

    public function testNumberFormatterProtoCurrencyCodeIsNotUsedForOtherCurrencies(): void
    {
        $proto = new \NumberFormatter('en_US', \NumberFormatter::CURRENCY);
        $proto->setTextAttribute(\NumberFormatter::CURRENCY_CODE, 'EUR');
        $ext = new IntlExtension(null, $proto);

        $this->assertSame('1,234.567', $ext->formatNumber(1234.567));
        $this->assertSame('26%', $ext->formatNumber(0.256, [], 'percent'));
        $this->assertSame('-$1,234.50', $ext->formatCurrency(-1234.5, 'USD'));
        $this->assertSame('€1,234.50', $ext->formatCurrency(1234.5, 'EUR', [], 'en_GB'));
    }

    /**
     * @dataProvider getCurrencyCodes
     */
    #[DataProvider('getCurrencyCodes')]
    public function testNumberFormatterProtoCurrencyWithoutSymbol(string $currencyCode): void
    {
        $proto = new \NumberFormatter('en_US', \NumberFormatter::CURRENCY);
        $proto->setTextAttribute(\NumberFormatter::CURRENCY_CODE, $currencyCode);
        $proto->setTextAttribute(\NumberFormatter::POSITIVE_PREFIX, '');
        $proto->setTextAttribute(\NumberFormatter::NEGATIVE_PREFIX, '-');
        $ext = new IntlExtension(null, $proto);

        $this->assertSame('1.50', $ext->formatCurrency(1.5, 'EUR'));
        $this->assertSame('-1.50', $ext->formatCurrency(-1.5, 'EUR'));
        $this->assertSame('1,234.567', $ext->formatNumber(1234.567));
        $this->assertSame('26%', $ext->formatNumber(0.256, [], 'percent'));
    }

    public static function getCurrencyCodes(): iterable
    {
        yield 'default currency' => ['USD'];
        yield 'other currency' => ['EUR'];
    }

    public function testNumberFormatterProtoAffixesOnlyApplyToItsStyle(): void
    {
        $proto = new \NumberFormatter('de_DE', \NumberFormatter::CURRENCY);
        $proto->setTextAttribute(\NumberFormatter::POSITIVE_SUFFIX, '');
        $proto->setTextAttribute(\NumberFormatter::NEGATIVE_SUFFIX, '');
        $ext = new IntlExtension(null, $proto);

        $this->assertSame('1.234,50', $ext->formatCurrency(1234.5, 'EUR'));
        $this->assertSame((new \NumberFormatter('de_DE', \NumberFormatter::PERCENT))->format(0.256), $ext->formatNumber(0.256, [], 'percent'));
    }

    public function testNumberFormatterProtoWithRuleBasedStyle(): void
    {
        $ext = new IntlExtension(null, new \NumberFormatter('en_US', \NumberFormatter::SPELLOUT));

        $this->assertSame('1,234.567', $ext->formatNumber(1234.567));
        $this->assertSame('forty-two', $ext->formatNumber(42, [], 'spellout'));
    }

    public function testNumberFormatterProtoDecimalWithMultiplier(): void
    {
        $proto = new \NumberFormatter('en_US', \NumberFormatter::DECIMAL);
        $proto->setAttribute(\NumberFormatter::MULTIPLIER, 100);
        $ext = new IntlExtension(null, $proto);

        $this->assertSame('25.6', $ext->formatNumber(0.256));
    }

    public function testNumberFormatterProtoLocaleIsUsedWhenNoLocaleIsGiven(): void
    {
        $ext = new IntlExtension(null, new \NumberFormatter('en_US', \NumberFormatter::DECIMAL));
        $default = \Locale::getDefault();
        \Locale::setDefault('fr_FR');

        try {
            $this->assertSame('1,234.5', $ext->formatNumber(1234.5));
            $this->assertSame('forty-two', $ext->formatNumber(42, [], 'spellout'));
            $this->assertSame((new \NumberFormatter('fr_FR', \NumberFormatter::DECIMAL))->format(1234.5), $ext->formatNumber(1234.5, [], 'decimal', 'default', 'fr_FR'));
        } finally {
            \Locale::setDefault($default);
        }
    }

    public function testNumberFormatterProtoWithPattern(): void
    {
        $ext = new IntlExtension(null, new \NumberFormatter('en_US', \NumberFormatter::PATTERN_DECIMAL, '0.00 kg'));
        $default = \Locale::getDefault();
        \Locale::setDefault('en_US');

        try {
            $this->assertSame('1234.50 kg', $ext->formatNumber(1234.5));
        } finally {
            \Locale::setDefault($default);
        }
    }

    public function testNumberFormatterProtoWithPatternDoesNotDependOnTheDefaultLocaleOfThePreviousCalls(): void
    {
        $ext = new IntlExtension(null, new \NumberFormatter('en_US', \NumberFormatter::PATTERN_DECIMAL, '#,##0.00 kg'));
        $default = \Locale::getDefault();

        try {
            \Locale::setDefault('fr_FR');
            $ext->formatNumber(1234.5);
            \Locale::setDefault('en_US');

            $this->assertSame('1.234,50 kg', $ext->formatNumber(1234.5, [], 'decimal', 'default', 'de'));
        } finally {
            \Locale::setDefault($default);
        }
    }

    public function testNumberFormatterProtoWithPercentPattern(): void
    {
        $ext = new IntlExtension(null, new \NumberFormatter('en_US', \NumberFormatter::PATTERN_DECIMAL, '0.00%'));
        $default = \Locale::getDefault();
        \Locale::setDefault('en_US');

        try {
            $this->assertSame('25.60%', $ext->formatNumber(0.256));
            $this->assertSame('25.60%', $ext->formatNumber(0.256, [], 'percent'));
            $this->assertSame('25,60%', $ext->formatNumber(0.256, [], 'decimal', 'default', 'de'));
        } finally {
            \Locale::setDefault($default);
        }
    }

    public function testNumberAttributesOverrideTheFormatterProto(): void
    {
        $proto = new \NumberFormatter('en_US', \NumberFormatter::DECIMAL);
        $this->assertSame('1.50', (new IntlExtension(null, $proto))->formatNumber(1.5, ['fraction_digit' => 2]));

        $proto->setAttribute(\NumberFormatter::FRACTION_DIGITS, 3);
        $this->assertSame('1.50', (new IntlExtension(null, $proto))->formatNumber(1.5, ['fraction_digit' => 2]));
    }

    public function testFormatDateTimeSkeleton(): void
    {
        $env = new Environment(new ArrayLoader());
        $ext = new IntlExtension();
        $date = new \DateTimeImmutable('2026-12-22T13:37:00+00:00');
        $pattern = (new \IntlDatePatternGenerator('en_US'))->getBestPattern('yMMMMdHm');
        $formatter = new \IntlDateFormatter('en_US', \IntlDateFormatter::MEDIUM, \IntlDateFormatter::MEDIUM, 'UTC', \IntlDateFormatter::GREGORIAN, $pattern);

        $this->assertSame($formatter->format($date), $ext->formatDateTime($env, $date, pattern: '::yMMMMdHm', timezone: 'UTC', locale: 'en_US'));
    }

    public function testDateSkeletonUsesTheFormatterLocale(): void
    {
        $env = new Environment(new ArrayLoader());
        $ext = new IntlExtension();
        $proto = new \IntlDateFormatter('de', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', pattern: '::yMMMMd');
        $extWithProto = new IntlExtension($proto);
        $date = new \DateTimeImmutable('2026-12-22T13:37:00+00:00');
        $default = \Locale::getDefault();

        try {
            \Locale::setDefault('en_US');
            $this->assertSame('December 22, 2026', $ext->formatDate($env, $date, pattern: '::yMMMMd', timezone: 'UTC'));
            $this->assertSame('22. Dezember 2026', $extWithProto->formatDateTime($env, $date, pattern: '::yMMMMd', timezone: 'UTC'));
            $this->assertSame($proto->format($date), $extWithProto->formatDateTime($env, $date, timezone: 'UTC'));
            $this->assertSame('December 22, 2026', $extWithProto->formatDateTime($env, $date, pattern: '::yMMMMd', timezone: 'UTC', locale: ''));

            \Locale::setDefault('es');
            $this->assertSame('22 de diciembre de 2026', $ext->formatDate($env, $date, pattern: '::yMMMMd', timezone: 'UTC'));
            $this->assertSame('22 de diciembre de 2026', $extWithProto->formatDateTime($env, $date, pattern: '::yMMMMd', timezone: 'UTC', locale: ''));
        } finally {
            \Locale::setDefault($default);
        }
    }

    #[DataProvider('provideInvalidDateSkeletons')]
    public function testInvalidDateSkeletonThrows(string $pattern, string $message): void
    {
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage($message);

        $env = new Environment(new ArrayLoader());
        (new IntlExtension())->formatDate($env, '2026-12-22', pattern: $pattern, timezone: 'UTC', locale: 'en_US');
    }

    public static function provideInvalidDateSkeletons(): iterable
    {
        yield 'empty' => ['::', 'The ICU date skeleton must not be empty.'];
        yield 'blank' => [':: ', 'Unable to resolve the ICU date skeleton " ".'];
        yield 'unknown fields' => ['::foo', 'Unable to resolve the ICU date skeleton "foo".'];
        yield 'invalid UTF-8' => ["::\xff", 'Unable to resolve the ICU date skeleton'];
    }

    public function testInvalidDateSkeletonThrowsWithIntlExceptions(): void
    {
        $useExceptions = ini_set('intl.use_exceptions', '1');

        try {
            (new IntlExtension())->formatDate(new Environment(new ArrayLoader()), '2026-12-22', pattern: "::\xff", timezone: 'UTC', locale: 'en_US');
            $this->fail('A RuntimeError should have been thrown.');
        } catch (RuntimeError $e) {
            $this->assertInstanceOf(\IntlException::class, $e->getPrevious());
        } finally {
            ini_set('intl.use_exceptions', $useExceptions);
        }
    }

    public function testDateSkeletonIgnoresRelativeStyles(): void
    {
        $env = new Environment(new ArrayLoader());
        $date = new \DateTimeImmutable('2026-12-22T13:37:00+00:00');
        $proto = new \IntlDateFormatter('en_US', \IntlDateFormatter::RELATIVE_SHORT, \IntlDateFormatter::NONE, 'UTC');

        $this->assertSame('December', (new IntlExtension())->formatDateTime($env, $date, 'relative_short', pattern: '::MMMM', timezone: 'UTC', locale: 'en_US'));
        $this->assertSame('December', (new IntlExtension($proto))->formatDateTime($env, $date, pattern: '::MMMM', timezone: 'UTC'));
    }

    public function testDateSkeletonUsesTheFormatterCalendar(): void
    {
        $env = new Environment(new ArrayLoader());
        $ext = new IntlExtension();
        $date = new \DateTimeImmutable('2026-12-22T13:37:00+00:00');
        $locale = 'ja_JP@calendar=japanese';

        $gregorian = $ext->formatDate($env, $date, pattern: '::yMMMMd', timezone: 'UTC', calendar: 'gregorian', locale: $locale);
        $pattern = (new \IntlDatePatternGenerator('ja_JP@calendar=gregorian'))->getBestPattern('yMMMMd');
        $this->assertSame((new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, $pattern))->format($date), $gregorian);
        $this->assertStringContainsString('2026', $gregorian);

        $japanese = $ext->formatDate($env, $date, pattern: '::yMMMMd', timezone: 'UTC', calendar: 'traditional', locale: $locale);
        $pattern = (new \IntlDatePatternGenerator($locale))->getBestPattern('yMMMMd');
        $this->assertSame((new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::TRADITIONAL, $pattern))->format($date), $japanese);
        $this->assertStringNotContainsString('2026', $japanese);
    }

    /**
     * @param \Closure(IntlExtension): (string|int) $format
     */
    #[DataProvider('provideEmptyLocaleCalls')]
    public function testEmptyLocaleFollowsTheDefaultLocale(\Closure $format, string|int $english, string|int $swedish): void
    {
        $ext = new IntlExtension();
        $default = \Locale::getDefault();

        try {
            \Locale::setDefault('en_US');
            $this->assertSame($english, $format($ext));

            \Locale::setDefault('sv');
            $this->assertSame($swedish, $format($ext));
        } finally {
            \Locale::setDefault($default);
        }
    }

    public static function provideEmptyLocaleCalls(): iterable
    {
        yield 'date' => [static fn (IntlExtension $ext) => $ext->formatDate(new Environment(new ArrayLoader()), '2026-12-22', pattern: 'MMMM d', timezone: 'UTC', locale: ''), 'December 22', 'december 22'];
        yield 'number' => [static fn (IntlExtension $ext) => $ext->formatNumber(1234.5, locale: ''), '1,234.5', "1\u{A0}234,5"];
        yield 'currency' => [static fn (IntlExtension $ext) => $ext->formatCurrency(1234.5, 'EUR', locale: ''), '€1,234.50', "1\u{A0}234,50\u{A0}€"];
        yield 'collation' => [static fn (IntlExtension $ext) => $ext->collate('å', 'z', ''), -1, 1];
        if (class_exists(\IntlListFormatter::class)) {
            yield 'list' => [static fn (IntlExtension $ext) => $ext->formatList(['a', 'b', 'c'], locale: ''), 'a, b, and c', 'a, b och c'];
        }
        if (class_exists(\IntlNumberRangeFormatter::class)) {
            yield 'number range' => [static fn (IntlExtension $ext) => $ext->formatNumberRange(1.5, 1.5, locale: ''), '1.5', '1,5'];
        }
    }

    public function testDateFormatterCacheIsBounded(): void
    {
        $ext = new IntlExtension();
        $env = new Environment(new ArrayLoader());
        $date = new \DateTime('2020-02-20T13:37:00+00:00');

        for ($i = 0; $i < 250; ++$i) {
            $ext->formatDateTime($env, $date, 'medium', 'medium', 'yyyy-MM-dd-'.$i, 'UTC', 'gregorian', 'en_US');
        }

        $cache = (new \ReflectionProperty(IntlExtension::class, 'dateFormatters'))->getValue($ext);
        $this->assertLessThanOrEqual(100, \count($cache));
        $this->assertSame(
            '2020-02-20-249',
            $ext->formatDateTime($env, $date, 'medium', 'medium', 'yyyy-MM-dd-249', 'UTC', 'gregorian', 'en_US')
        );
    }

    public function testNumberFormatterCacheIsBounded(): void
    {
        $ext = new IntlExtension();

        for ($i = 0; $i < 250; ++$i) {
            $ext->formatNumber(1, ['multiplier' => $i + 1], 'decimal', 'default', 'en_US');
        }

        $cache = (new \ReflectionProperty(IntlExtension::class, 'numberFormatters'))->getValue($ext);
        $this->assertLessThanOrEqual(100, \count($cache));
        $this->assertGreaterThan(1, \count($cache));
    }

    public function testDateFormatterCacheSkipsLongPatterns(): void
    {
        $ext = new IntlExtension();
        $env = new Environment(new ArrayLoader());
        $date = new \DateTime('2020-02-20T13:37:00+00:00');
        $text = str_repeat('a', 5000);

        $this->assertSame($text, $ext->formatDateTime($env, $date, 'medium', 'medium', "'$text'", 'UTC', 'gregorian', 'en_US'));
        $this->assertSame('2020-02-20', $ext->formatDateTime($env, $date, 'medium', 'medium', 'yyyy-MM-dd', 'UTC', 'gregorian', 'en_US'));
        $this->assertCount(1, (new \ReflectionProperty(IntlExtension::class, 'dateFormatters'))->getValue($ext));
    }

    public function testNumberFormatterCacheSkipsLongSymbols(): void
    {
        $prototype = new \NumberFormatter('en_US', \NumberFormatter::DECIMAL);
        $prototype->setSymbol(\NumberFormatter::MINUS_SIGN_SYMBOL, str_repeat('-', 5000));
        $ext = new IntlExtension(null, $prototype);

        $this->assertSame(str_repeat('-', 5000).'1', $ext->formatNumber(-1, [], 'decimal', 'default', 'en_US'));
        $this->assertEmpty((new \ReflectionProperty(IntlExtension::class, 'numberFormatters'))->getValue($ext));
    }

    public function testFormatListThrowsOnFailure(): void
    {
        if (!class_exists('IntlListFormatter')) {
            $this->markTestSkipped('IntlListFormatter is not available.');
        }

        $strings = ['Alice', "\xB1\x31"];
        $formatter = new \IntlListFormatter('en', \IntlListFormatter::TYPE_AND, \IntlListFormatter::WIDTH_WIDE);
        if (false !== $formatter->format($strings)) {
            $this->markTestSkipped('IntlListFormatter accepts the malformed UTF-8 input.');
        }

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('Unable to format the given list: '.$formatter->getErrorMessage());

        (new IntlExtension())->formatList($strings, locale: 'en');
    }

    #[RequiresPhp('>= 8.6')]
    public function testFormatNumberRangeUsesTheLocaleOfTheNumberFormatterPrototype(): void
    {
        $ext = new IntlExtension(null, new \NumberFormatter('fr', \NumberFormatter::DECIMAL));

        $this->assertSame('1,5–2,5', $ext->formatNumberRange(1.5, 2.5));
        $this->assertSame('1.5–2.5', $ext->formatNumberRange(1.5, 2.5, locale: 'en'));
    }

    /**
     * @param array<string, string> $arguments
     */
    #[RequiresPhp('>= 8.6')]
    #[DataProvider('provideInvalidNumberRangeArguments')]
    public function testFormatNumberRangeThrowsOnInvalidArguments(array $arguments, string $message): void
    {
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage($message);

        (new IntlExtension())->formatNumberRange(25, 35, ...$arguments);
    }

    public static function provideInvalidNumberRangeArguments(): iterable
    {
        yield 'skeleton' => [['skeleton' => 'foo'], 'The number skeleton "foo" is not valid.'];
        yield 'collapse' => [['collapse' => 'foo'], 'The range collapse "foo" does not exist, known collapses are: "auto", "none", "unit", "all".'];
        yield 'identity fallback' => [['identityFallback' => 'foo'], 'The range identity fallback "foo" does not exist, known identity fallbacks are: "single_value", "approximately_or_single_value", "approximately", "range".'];
    }

    #[RequiresPhp('>= 8.6')]
    public function testNumberRangeFormatterCacheIsBounded(): void
    {
        $ext = new IntlExtension();

        for ($i = 0; $i < 250; ++$i) {
            $ext->formatNumberRange(25, 35, 'scale/'.($i + 1), locale: 'en');
        }

        $this->assertSame('6,250–8,750', $ext->formatNumberRange(25, 35, 'scale/250', locale: 'en'));
        $this->assertCount(100, (new \ReflectionProperty(IntlExtension::class, 'numberRangeFormatters'))->getValue($ext));
    }

    #[RequiresPhp('>= 8.6')]
    public function testNumberRangeFormatterCacheSkipsLongSkeletons(): void
    {
        $ext = new IntlExtension();

        $this->assertSame('25–35', $ext->formatNumberRange(25, 35, 'group-auto'.str_repeat(' ', 5000), locale: 'en'));
        $this->assertEmpty((new \ReflectionProperty(IntlExtension::class, 'numberRangeFormatters'))->getValue($ext));
    }

    public function testCollateDependsOnTheLocale(): void
    {
        $ext = new IntlExtension();

        // Czech sorts "ch" after "h"
        $this->assertSame(1, $ext->collate('chata', 'hrad', 'cs'));
        $this->assertSame(-1, $ext->collate('chata', 'hrad', 'en'));

        // German sorts "Ö" with "O", Swedish after "Z"
        $this->assertSame(-1, $ext->collate('Öl', 'Zoo', 'de'));
        $this->assertSame(1, $ext->collate('Öl', 'Zoo', 'sv'));
    }

    public function testCollateUsesTheDefaultLocale(): void
    {
        $default = \Locale::getDefault();
        \Locale::setDefault('cs');

        try {
            $this->assertSame(1, (new IntlExtension())->collate('chata', 'hrad'));
        } finally {
            \Locale::setDefault($default);
        }
    }

    public function testCollateComparesNullAsAnEmptyString(): void
    {
        $ext = new IntlExtension();

        $this->assertSame(-1, $ext->collate(null, 'a', 'en'));
        $this->assertSame(0, $ext->collate(null, '', 'en'));
    }

    public function testCollateThrowsOnInvalidUtf8(): void
    {
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('Unable to compare the given strings: ');

        (new IntlExtension())->collate('a', "\xff", 'fr');
    }

    public function testCollatorCacheIsBounded(): void
    {
        $ext = new IntlExtension();

        for ($i = 0; $i < 250; ++$i) {
            $ext->collate('a', 'b', 'en_US@x='.$i);
        }

        $cache = (new \ReflectionProperty(IntlExtension::class, 'collators'))->getValue($ext);
        $this->assertLessThanOrEqual(100, \count($cache));
        $this->assertGreaterThan(1, \count($cache));
    }
}
