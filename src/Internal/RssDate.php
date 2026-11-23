<?php

declare(strict_types=1);

namespace TickerTape\Internal;

use DateTimeImmutable;
use TickerTape\Issue;
use TickerTape\ObservedValue;
use TickerTape\Severity;
use TickerTape\SourceLocation;
use TickerTape\Validity;

/** @internal */
final class RssDate
{
    private const SYNTAX = <<<'REGEX'
        ~\A
        (?:(?<weekday>Mon|Tue|Wed|Thu|Fri|Sat|Sun)[\x20\t\r\n]*+,[\x20\t\r\n]++)?
        (?<day>[0-9]{1,2})[\x20\t\r\n]++
        (?<month>Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[\x20\t\r\n]++
        (?<year>[0-9]{4}|[0-9]{2})[\x20\t\r\n]++
        (?<hour>[0-9]{2}):(?<minute>[0-9]{2})(?::(?<second>[0-9]{2}))?
        (?:[\x20\t\r\n]++(?<zone>[^\x20\t\r\n]++))?
        \z~ix
        REGEX;

    private const MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    private const ZONES = [
        'UT' => '+0000', 'GMT' => '+0000', 'UTC' => '+0000', 'Z' => '+0000',
        'EST' => '-0500', 'EDT' => '-0400', 'CST' => '-0600', 'CDT' => '-0500',
        'MST' => '-0700', 'MDT' => '-0600', 'PST' => '-0800', 'PDT' => '-0700',
        // RFC 822's military offsets differ from later mail standards.
        'A' => '-0100', 'B' => '-0200', 'C' => '-0300', 'D' => '-0400', 'E' => '-0500', 'F' => '-0600',
        'G' => '-0700', 'H' => '-0800', 'I' => '-0900', 'K' => '-1000', 'L' => '-1100', 'M' => '-1200',
        'N' => '+0100', 'O' => '+0200', 'P' => '+0300', 'Q' => '+0400', 'R' => '+0500', 'S' => '+0600',
        'T' => '+0700', 'U' => '+0800', 'V' => '+0900', 'W' => '+1000', 'X' => '+1100', 'Y' => '+1200',
    ];

    /** @return ObservedValue<DateTimeImmutable> */
    public static function interpret(string $raw, SourceLocation $location): ObservedValue
    {
        $text = Fields::trim($raw);
        if (!preg_match(self::SYNTAX, $text, $parts, PREG_UNMATCHED_AS_NULL)
            || str_contains($parts['zone'] ?? '', '(')) {
            if (self::otherFormat($text)) {
                return Fields::problem($raw, Validity::Unsupported, 'date.unsupported-format',
                    'The date uses an unsupported representation.', $location);
            }

            return Fields::problem($raw, Validity::Invalid, 'date.invalid-syntax',
                'The date does not match the RSS date syntax.', $location);
        }

        $month = self::MONTHS[strtolower($parts['month'])];
        $day = (int) $parts['day'];
        $year = (int) $parts['year'];
        $shortYear = strlen($parts['year']) === 2;
        if ($shortYear) {
            $year += $year < 50 ? 2000 : 1900;
        }
        if (!checkdate($month, $day, $year)) {
            return Fields::problem($raw, Validity::Invalid, 'date.invalid-calendar-date',
                'The date has an impossible calendar day.', $location);
        }
        $hour = (int) $parts['hour'];
        $minute = (int) $parts['minute'];
        $second = (int) ($parts['second'] ?? '0');
        if ($hour > 23 || $minute > 59 || $second > 59) {
            return Fields::problem($raw, Validity::Invalid, 'date.invalid-time',
                'The date has an impossible clock time.', $location);
        }

        if ($parts['zone'] === null) {
            return Fields::problem($raw, Validity::Ambiguous, 'date.missing-zone',
                'The date does not specify a time zone.', $location);
        }
        $zone = strtoupper($parts['zone']);
        $offset = self::ZONES[$zone] ?? $zone;
        if (!isset(self::ZONES[$zone]) && preg_match('/\A[A-Z]+\z|\A[A-Z_]+(?:\/[A-Z0-9_+.-]+)+\z/', $zone)) {
            return Fields::problem($raw, Validity::Unsupported, 'date.unsupported-zone',
                'The date uses an unsupported time zone.', $location);
        }
        if (!preg_match('/\A[+-]([0-9]{2})([0-9]{2})\z/', $offset, $digits)
            || (int) $digits[1] > 23 || (int) $digits[2] > 59) {
            return Fields::problem($raw, Validity::Invalid, 'date.invalid-zone',
                'The date has an invalid time zone offset.', $location);
        }
        $value = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s O',
            sprintf('%04d-%02d-%02d %02d:%02d:%02d %s', $year, $month, $day, $hour, $minute, $second, $offset),
        );
        if ($value === false) {
            return Fields::problem($raw, Validity::Unsupported, 'date.unsupported-format',
                'The date cannot be represented on this platform.', $location);
        }

        $issues = [];
        if ($shortYear) {
            $issues[] = new Issue('date.two-digit-year', Severity::Warning,
                'The date uses a two-digit year.', $location);
        }
        if (strlen($zone) === 1 && $zone !== 'Z') {
            $issues[] = new Issue('date.military-zone', Severity::Warning,
                'The time zone uses the RFC 822 military offset convention.', $location);
        }
        if ($zone === '-0000') {
            $issues[] = new Issue('date.unknown-local-offset', Severity::Warning,
                'The date gives UTC time with an unknown local offset.', $location);
        }
        if ($parts['weekday'] !== null && strcasecmp($parts['weekday'], $value->format('D')) !== 0) {
            $issues[] = new Issue('date.weekday-mismatch', Severity::Warning,
                'The weekday differs from the supplied calendar date.', $location);
        }

        return new ObservedValue($raw, $value, Validity::Valid, $issues);
    }

    private static function otherFormat(string $text): bool
    {
        if (preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}(?:[Tt ].*)?\z/s', $text)) {
            return true;
        }

        if (!str_contains($text, '(')) {
            return false;
        }

        // Identify comments without interpreting them, including escaped and nested delimiters.
        $plain = '';
        $depth = 0;
        for ($i = 0, $length = strlen($text); $i < $length; ++$i) {
            $character = $text[$i];
            if ($character === '(') {
                if ($depth++ === 0) {
                    $plain .= ' ';
                }
            } elseif ($character === ')' && $depth > 0) {
                --$depth;
            } elseif ($character === '\\' && $depth > 0) {
                ++$i;
            } elseif ($depth === 0) {
                $plain .= $character;
            }
        }

        return $depth === 0 && preg_match(self::SYNTAX, Fields::trim($plain)) === 1;
    }
}
