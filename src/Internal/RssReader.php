<?php

declare(strict_types=1);

namespace TickerTape\Internal;

use TickerTape\Category;
use TickerTape\Enclosure;
use TickerTape\Feed;
use TickerTape\Issue;
use TickerTape\Item;
use TickerTape\ItemCollection;
use TickerTape\ObservedValue;
use TickerTape\ParseException;
use TickerTape\Severity;
use TickerTape\SourceElement;
use TickerTape\Validity;

/** @internal */
final class RssReader
{
    public static function feed(SourceElement $root): Feed
    {
        if ($root->namespaceUri !== null || $root->localName !== 'rss'
            || $root->attribute('version')?->value !== '2.0') {
            throw new ParseException([new Issue(
                'feed.unsupported-format', Severity::Error, 'The document is not RSS 2.0.', $root->location,
            )]);
        }

        $channels = $root->elements('channel');
        if ($channels === []) {
            throw new ParseException([new Issue(
                'rss.missing-channel', Severity::Error, 'The RSS document has no channel.', $root->location,
            )]);
        }
        if (count($channels) > 1) {
            throw new ParseException(array_map(
                static fn (SourceElement $channel): Issue => new Issue(
                    'rss.duplicate-channel', Severity::Error, 'The RSS document has multiple channels.', $channel->location,
                ),
                $channels,
            ));
        }
        $channel = $channels[0];

        return new Feed(
            title: Fields::scalar($channel, 'title', Fields::nonEmptyText(...), required: true),
            description: Fields::scalar($channel, 'description', Fields::text(...), required: true),
            link: Fields::scalar($channel, 'link', UriSyntax::interpret(...), required: true),
            language: Fields::scalar($channel, 'language', Fields::nonEmptyText(...)),
            publishedAt: Fields::scalar($channel, 'pubDate', RssDate::interpret(...)),
            lastBuiltAt: Fields::scalar($channel, 'lastBuildDate', RssDate::interpret(...)),
            categories: self::categories($channel),
            items: new ItemCollection($channel),
            issues: [...self::misplaced($root, 'channel'), ...self::misplaced($channel, 'item')],
            source: $channel,
            root: $root,
        );
    }

    public static function item(SourceElement $source): Item
    {
        $issues = self::misplaced($source, 'enclosure');
        $title = Fields::scalar($source, 'title', Fields::nonEmptyText(...));
        $description = Fields::scalar($source, 'description', Fields::text(...));
        if ($title->validity === Validity::Absent && $description->validity === Validity::Absent) {
            $issues[] = new Issue(
                'rss.item-missing-title-or-description', Severity::Error,
                'An item requires a title or description.', $source->location,
            );
        }

        $guid = Fields::scalar($source, 'guid', Fields::nonEmptyText(...));
        $guids = $source->elements('guid');
        $permalink = self::permalink($source, $guids);
        if ($guid->isValid() && ($permalink->value === true || $permalink->validity === Validity::Absent)
            && $guids !== [] && !UriSyntax::interpret($guid->value, $guids[0]->location)->isValid()) {
            $guid = new ObservedValue($guid->raw, $guid->value, Validity::Valid, [
                new Issue('guid.permalink-url', Severity::Warning,
                    'The GUID is declared as a permalink but is not a supported absolute URI.', $guids[0]->location),
            ]);
        }

        $enclosures = [];
        foreach ($source->childElements('enclosure') as $enclosure) {
            $enclosures[] = new Enclosure(
                url: Fields::attribute($enclosure, 'url', UriSyntax::interpret(...), required: true),
                length: Fields::attribute($enclosure, 'length', RssAttributes::length(...), required: true),
                type: Fields::attribute($enclosure, 'type', RssAttributes::mediaType(...), required: true),
                source: $enclosure,
            );
        }

        return new Item(
            title: $title,
            description: $description,
            link: Fields::scalar($source, 'link', UriSyntax::interpret(...)),
            guid: $guid,
            content: Fields::scalar($source, 'encoded', Fields::text(...),
                namespaceUri: 'http://purl.org/rss/1.0/modules/content/'),
            guidIsPermaLink: $permalink,
            publishedAt: Fields::scalar($source, 'pubDate', RssDate::interpret(...)),
            enclosures: $enclosures,
            categories: self::categories($source),
            issues: $issues,
            source: $source,
        );
    }

    /**
     * @param list<SourceElement> $guids
     * @return ObservedValue<bool>
     */
    private static function permalink(SourceElement $item, array $guids): ObservedValue
    {
        if ($guids === []) {
            return Fields::absent($item->location);
        }
        if (count($guids) === 1) {
            return Fields::attribute($guids[0], 'isPermaLink', RssAttributes::permalink(...));
        }

        $issues = [];
        foreach ($guids as $guid) {
            $attribute = $guid->attribute('isPermaLink');
            if ($attribute !== null) {
                $issues[] = new Issue(
                    'guid.multiple-owners', Severity::Warning,
                    'Multiple GUID elements prevent selecting a single owner for the permalink flag.',
                    $attribute->location,
                );
            }
        }

        return $issues === []
            ? Fields::absent($item->location)
            : new ObservedValue(null, null, Validity::Ambiguous, $issues);
    }

    /** @return list<Category> */
    private static function categories(SourceElement $owner): array
    {
        $categories = [];
        foreach ($owner->childElements('category') as $source) {
            $categories[] = new Category(
                Fields::element($source, Fields::nonEmptyText(...)),
                Fields::attribute($source, 'domain', Fields::text(...)),
                $source,
            );
        }

        return $categories;
    }

    /** @return list<Issue> */
    private static function misplaced(SourceElement $owner, string $allowed): array
    {
        $issues = [];
        foreach ($owner->childElements() as $child) {
            if ($child->namespaceUri === null && $child->localName !== $allowed
                && in_array($child->localName, ['channel', 'item', 'enclosure'], true)) {
                $issues[] = new Issue(
                    'rss.misplaced-element', Severity::Warning,
                    'An RSS structural element is in an unexpected location.', $child->location,
                );
            }
        }

        return $issues;
    }
}
