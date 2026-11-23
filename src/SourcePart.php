<?php

declare(strict_types=1);

namespace TickerTape;

final readonly class SourcePart
{
    /** @internal */
    public function __construct(
        public SourcePartKind $kind,
        public string $value,
        public ?string $target = null,
    ) {}
}
