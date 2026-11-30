<?php

declare(strict_types=1);

namespace TickerTape\Internal;

use TickerTape\ObservedValue;
use TickerTape\SourceLocation;
use TickerTape\Validity;

/** @internal */
final class RssAttributes
{
    /** @return ObservedValue<int> */
    public static function length(string $raw, SourceLocation $location): ObservedValue
    {
        $text = Fields::trim($raw);
        if (!preg_match('/\A[0-9]+\z/', $text)) {
            return Fields::problem($raw, Validity::Invalid, 'length.invalid-syntax',
                'The enclosure length must be a non-negative decimal integer.', $location);
        }
        $digits = ltrim($text, '0');
        $maximum = (string) PHP_INT_MAX;
        if (strlen($digits) > strlen($maximum)
            || (strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0)) {
            return Fields::problem($raw, Validity::Unsupported, 'length.out-of-range',
                'The enclosure length exceeds the platform integer range.', $location);
        }

        return new ObservedValue($raw, (int) $digits, Validity::Valid);
    }

    /** @return ObservedValue<string> */
    public static function mediaType(string $raw, SourceLocation $location): ObservedValue
    {
        $parts = explode(';', Fields::trim($raw), 2);
        $base = Fields::trim($parts[0]);
        [$type, $subtype] = explode('/', $base, 2) + [1 => ''];
        if (!self::mimeToken($type) || !self::mimeToken($subtype)) {
            return Fields::problem($raw, Validity::Invalid, 'type.invalid-syntax',
                'The enclosure type must be one MIME type and subtype.', $location);
        }
        if (isset($parts[1])) {
            return Fields::problem($raw, Validity::Unsupported, 'type.unsupported-parameters',
                'Media type parameters are unsupported.', $location);
        }

        return new ObservedValue($raw, $base, Validity::Valid);
    }

    private static function mimeToken(string $text): bool
    {
        return preg_match('/\A[\x21-\x7e]+\z/', $text) === 1
            && strcspn($text, '()<>@,;:\\"/[]?=*') === strlen($text);
    }

    /** @return ObservedValue<bool> */
    public static function permalink(string $raw, SourceLocation $location): ObservedValue
    {
        return match ($raw) {
            'true', 'false' => new ObservedValue($raw, $raw === 'true', Validity::Valid),
            default => Fields::problem($raw, Validity::Invalid, 'guid.invalid-permalink-flag',
                'The GUID permalink flag must be true or false.', $location),
        };
    }
}
