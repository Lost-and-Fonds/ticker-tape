<?php

declare(strict_types=1);

namespace TickerTape;

use DateTimeImmutable;

final readonly class Item
{
    /**
     * @internal
     * @param ObservedValue<string> $title
     * @param ObservedValue<string> $description
     * @param ObservedValue<string> $link
     * @param ObservedValue<string> $guid
     * @param ObservedValue<string> $content
     * @param ObservedValue<bool> $guidIsPermaLink
     * @param ObservedValue<DateTimeImmutable> $publishedAt
     * @param list<Enclosure> $enclosures
     * @param list<Category> $categories
     * @param list<Issue> $issues
     */
    public function __construct(
        public ObservedValue $title,
        public ObservedValue $description,
        public ObservedValue $link,
        public ObservedValue $guid,
        public ObservedValue $content,
        public ObservedValue $guidIsPermaLink,
        public ObservedValue $publishedAt,
        public array $enclosures,
        public array $categories,
        public array $issues,
        public SourceElement $source,
    ) {}
}
