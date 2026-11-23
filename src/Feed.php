<?php

declare(strict_types=1);

namespace TickerTape;

use TickerTape\Internal\RssReader;
use TickerTape\Internal\XmlLoader;

final readonly class Feed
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
        public ItemCollection $items,
        public array $issues,
        public SourceElement $source,
        public SourceElement $root,
    ) {}

    public static function parse(string $xml): Feed
    {
        return RssReader::feed(XmlLoader::load($xml));
    }
}
