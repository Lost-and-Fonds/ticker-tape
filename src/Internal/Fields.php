<?php

declare(strict_types=1);

namespace TickerTape\Internal;

use TickerTape\Issue;
use TickerTape\ObservedValue;
use TickerTape\Severity;
use TickerTape\SourceElement;
use TickerTape\SourceLocation;
use TickerTape\Validity;

/** @internal */
final class Fields
{
    /**
     * @template T
     * @param callable(string, SourceLocation): ObservedValue<T> $interpret
     * @return ObservedValue<T>
     */
    public static function scalar(
        SourceElement $owner,
        string $name,
        callable $interpret,
        bool $required = false,
        ?string $namespaceUri = null,
    ): ObservedValue {
        $elements = $owner->elements($name, $namespaceUri);
        if ($elements === []) {
            return self::absent($owner->location, $required);
        }
        if (count($elements) > 1) {
            return self::repeated(array_map(
                static fn (SourceElement $element): SourceLocation => $element->location,
                $elements,
            ));
        }

        return self::element($elements[0], $interpret);
    }

    /**
     * @template T
     * @param callable(string, SourceLocation): ObservedValue<T> $interpret
     * @return ObservedValue<T>
     */
    public static function element(SourceElement $element, callable $interpret): ObservedValue
    {
        $raw = $element->text();
        foreach ($element->childElements() as $child) {
            return self::problem($raw, Validity::Unsupported, 'field.element-content',
                'A scalar field contains child markup.', $element->location);
        }

        return $interpret($raw, $element->location);
    }

    /**
     * @template T
     * @param callable(string, SourceLocation): ObservedValue<T> $interpret
     * @return ObservedValue<T>
     */
    public static function attribute(
        SourceElement $owner,
        string $name,
        callable $interpret,
        bool $required = false,
    ): ObservedValue {
        $attribute = $owner->attribute($name);

        return $attribute === null
            ? self::absent($owner->location, $required)
            : $interpret($attribute->value, $attribute->location);
    }

    /** @return ObservedValue<never> */
    public static function absent(SourceLocation $owner, bool $required = false): ObservedValue
    {
        return new ObservedValue(null, null, Validity::Absent, $required
            ? [new Issue('field.required', Severity::Error, 'A required field is missing.', $owner)]
            : []);
    }

    /**
     * @param list<SourceLocation> $locations
     * @return ObservedValue<never>
     */
    public static function repeated(array $locations): ObservedValue
    {
        $issues = array_map(
            static fn (SourceLocation $location): Issue => new Issue(
                'field.repeated', Severity::Warning, 'A single-valued field was supplied more than once.', $location,
            ),
            $locations,
        );

        return new ObservedValue(null, null, Validity::Ambiguous, $issues);
    }

    /** @return ObservedValue<string> */
    public static function text(string $raw, SourceLocation $location): ObservedValue
    {
        return new ObservedValue($raw, $raw, Validity::Valid);
    }

    /** @return ObservedValue<string> */
    public static function nonEmptyText(string $raw, SourceLocation $location): ObservedValue
    {
        if (self::trim($raw) === '') {
            return self::problem($raw, Validity::Invalid, 'text.empty', 'The field requires non-empty text.', $location);
        }

        return self::text($raw, $location);
    }

    /** @return ObservedValue<never> */
    public static function problem(
        string $raw,
        Validity $validity,
        string $code,
        string $message,
        SourceLocation $location,
    ): ObservedValue {
        $severity = $validity === Validity::Invalid ? Severity::Error : Severity::Warning;

        return new ObservedValue($raw, null, $validity, [new Issue($code, $severity, $message, $location)]);
    }

    public static function trim(string $raw): string
    {
        return trim($raw, " \t\r\n");
    }
}
