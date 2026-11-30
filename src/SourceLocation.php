<?php

declare(strict_types=1);

namespace TickerTape;

final readonly class SourceLocation
{
    /** @internal */
    public function __construct(
        public ?string $path = null,
        public ?int $line = null,
        public ?int $column = null,
    ) {}
}
