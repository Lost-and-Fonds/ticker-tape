<?php

declare(strict_types=1);

namespace TickerTape;

final readonly class Issue
{
    /** @internal */
    public function __construct(
        public string $code,
        public Severity $severity,
        public string $message,
        public SourceLocation $location,
    ) {}
}
