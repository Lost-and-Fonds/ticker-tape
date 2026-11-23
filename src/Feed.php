<?php

declare(strict_types=1);

namespace TickerTape;

use DateTimeImmutable;
use TickerTape\Internal\RssReader;
use TickerTape\Internal\XmlLoader;

final readonly class Feed
{
    /**
     * @internal
     * @param ObservedValue<string> $title
     * @param ObservedValue<string> $description
     * @param ObservedValue<string> $link
     * @param ObservedValue<string> $language
     * @param ObservedValue<DateTimeImmutable> $publishedAt
     * @param ObservedValue<DateTimeImmutable> $lastBuiltAt
     * @param list<Category> $categories
     * @param list<Issue> $issues
     */
    public function __construct(
        public ObservedValue $title,
        public ObservedValue $description,
        public ObservedValue $link,
        public ObservedValue $language,
        public ObservedValue $publishedAt,
        public ObservedValue $lastBuiltAt,
        public array $categories,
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
