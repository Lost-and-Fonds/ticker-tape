<?php

declare(strict_types=1);

namespace TickerTape;

final readonly class Item
{
    /**
     * @internal
     * @param ObservedValue<string> $title
     * @param ObservedValue<string> $description
     * @param list<Issue> $issues
     */
    public function __construct(
        public ObservedValue $title,
        public ObservedValue $description,
        public array $issues,
        public SourceElement $source,
    ) {}
}
