<?php

declare(strict_types=1);

namespace TickerTape;

final readonly class Category
{
    /**
     * @internal
     * @param ObservedValue<string> $name
     * @param ObservedValue<string> $domain
     */
    public function __construct(
        public ObservedValue $name,
        public ObservedValue $domain,
        public SourceElement $source,
    ) {}
}
