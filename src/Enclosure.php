<?php

declare(strict_types=1);

namespace TickerTape;

final readonly class Enclosure
{
    /**
     * @internal
     * @param ObservedValue<string> $url
     * @param ObservedValue<int> $length
     * @param ObservedValue<string> $type
     */
    public function __construct(
        public ObservedValue $url,
        public ObservedValue $length,
        public ObservedValue $type,
        public SourceElement $source,
    ) {}
}
