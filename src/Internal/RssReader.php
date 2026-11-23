<?php

declare(strict_types=1);

namespace TickerTape\Internal;

use TickerTape\Feed;
use TickerTape\Issue;
use TickerTape\Item;
use TickerTape\ItemCollection;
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

        return new Item($title, $description, $issues, $source);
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
