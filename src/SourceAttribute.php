<?php

declare(strict_types=1);

namespace TickerTape;

final readonly class SourceAttribute
{
    /** @internal */
    public function __construct(
        public ?string $namespaceUri,
        public ?string $prefix,
        public string $localName,
        public string $value,
        public SourceLocation $location,
    ) {}
}
