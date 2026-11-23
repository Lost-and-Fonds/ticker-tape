<?php

declare(strict_types=1);

namespace TickerTape;

/** @template-covariant T */
final readonly class ObservedValue
{
    /**
     * @internal
     * @param T|null $value
     * @param list<Issue> $issues
     */
    public function __construct(
        public ?string $raw,
        public mixed $value,
        public Validity $validity,
        public array $issues = [],
    ) {
        if (($validity === Validity::Valid) !== ($value !== null)) {
            throw new \InvalidArgumentException('Only a valid observation may have a non-null value.');
        }
    }

    /** @phpstan-assert-if-true !null $this->value */
    public function isValid(): bool
    {
        return $this->validity === Validity::Valid;
    }
}
