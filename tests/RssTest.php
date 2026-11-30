<?php

declare(strict_types=1);

namespace TickerTape\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TickerTape\Feed;
use TickerTape\Item;
use TickerTape\ParseException;
use TickerTape\Validity;

final class RssTest extends TestCase
{
    public function testItemsAreRepeatableAndIteratorsCanInterleave(): void
    {
        $feed = Feed::parse('<rss version="2.0"><channel><title>Channel</title><description>About</description>'
            . '<item><title>First</title></item><item><title>Second</title></item></channel></rss>');
        self::assertSame('Channel', $feed->title->value);
        self::assertSame('Channel', $feed->title->raw);
        self::assertTrue($feed->title->isValid());

        foreach (range(1, 2) as $pass) {
            $items = iterator_to_array($feed->items);
            self::assertSame([0, 1], array_keys($items));
            self::assertSame(['First', 'Second'], array_map(static fn (Item $item) => $item->title->value, $items));
        }
        $left = new \IteratorIterator($feed->items->getIterator());
        $right = new \IteratorIterator($feed->items->getIterator());
        $left->rewind();
        $left->next();
        $right->rewind();
        self::assertSame('Second', $left->current()->title->value);
        self::assertSame('First', $right->current()->title->value);
        self::assertSame('First', iterator_to_array($feed->items)[0]->title->value);
    }

    public function testItemFaultsRemainLocalAndNestedItemsRemainSourceData(): void
    {
        $feed = Feed::parse('<rss version="2.0" xmlns:p="urn:ext"><channel><title>C</title>'
            . '<p:item/><wrapper><item/></wrapper><enclosure/>'
            . '<item><item><title>Nested</title></item></item><item><title>Good</title></item>'
            . '</channel></rss>');
        self::assertSame(['rss.misplaced-element'], array_column($feed->issues, 'code'));
        $items = iterator_to_array($feed->items);
        self::assertCount(2, $items);
        self::assertSame(['rss.misplaced-element', 'rss.item-missing-title-or-description'], array_column($items[0]->issues, 'code'));
        self::assertSame('Good', $items[1]->title->value);
        self::assertSame(['rss.misplaced-element'], array_column($feed->issues, 'code'));
        self::assertCount(1, $feed->source->elements('item', 'urn:ext'));
        self::assertSame('Nested', $items[0]->source->elements('item')[0]->text());
    }

    public function testRepeatedScalarKeepsAllOccurrencesAndDistinguishesAbsenceAndEmptiness(): void
    {
        $feed = Feed::parse('<rss version="2.0"><channel><title>Same</title><title>Same</title><description/>'
            . '<item><title> </title></item></channel></rss>');
        self::assertSame(Validity::Ambiguous, $feed->title->validity);
        self::assertNull($feed->title->raw);
        self::assertNull($feed->title->value);
        self::assertSame(['Same', 'Same'], array_map(static fn ($source) => $source->text(), $feed->source->elements('title')));
        self::assertSame(['/*[1]/*[1]/*[1]', '/*[1]/*[1]/*[2]'], array_map(
            static fn ($issue) => $issue->location->path,
            $feed->title->issues,
        ));
        self::assertSame('', $feed->description->value);
        $item = iterator_to_array($feed->items)[0];
        self::assertSame(Validity::Invalid, $item->title->validity);
        self::assertSame(' ', $item->title->raw);
        self::assertSame(Validity::Absent, $item->description->validity);
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function rejectedEnvelopes(): iterable
    {
        yield 'Atom' => ['<feed xmlns="http://www.w3.org/2005/Atom"/>', 'feed.unsupported-format', 1];
        yield 'RSS 1.0' => ['<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"/>', 'feed.unsupported-format', 1];
        yield 'RSS 0.92' => ['<rss version="0.92"><channel/></rss>', 'feed.unsupported-format', 1];
        yield 'missing version' => ['<rss><channel/></rss>', 'feed.unsupported-format', 1];
        yield 'missing channel' => ['<rss version="2.0"/>', 'rss.missing-channel', 1];
        yield 'duplicate channels' => ['<rss version="2.0"><channel/><channel/></rss>', 'rss.duplicate-channel', 2];
    }

    #[DataProvider('rejectedEnvelopes')]
    public function testRejectsUnusableEnvelopes(string $xml, string $code, int $count): void
    {
        try {
            Feed::parse($xml);
            self::fail('Expected the RSS envelope to be rejected.');
        } catch (ParseException $failure) {
            self::assertSame(array_fill(0, $count, $code), array_column($failure->issues, 'code'));
            self::assertCount($count, array_unique(array_map(static fn ($issue) => $issue->location->path, $failure->issues)));
        }
    }
}
