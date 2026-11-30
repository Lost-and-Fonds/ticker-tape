<?php

declare(strict_types=1);

namespace TickerTape\Tests;

use IteratorIterator;
use PHPUnit\Framework\TestCase;
use TickerTape\Feed;
use TickerTape\Item;
use TickerTape\SourceElement;
use TickerTape\SourcePart;
use TickerTape\SourcePartKind;
use TickerTape\Validity;

final class MetamorphicTest extends TestCase
{
    private const CONTENT = 'http://purl.org/rss/1.0/modules/content/';
    private const XMLNS = 'http://www.w3.org/2000/xmlns/';
    private const DECLARATION = 'xmlns:content="' . self::CONTENT . '"';
    private const ESCAPED_CONTENT = '&lt;p&gt;Tea &amp; cake&lt;/p&gt;';

    public function testRenamingPrefixKeepsExpandedNameAndChangesSourcePrefix(): void
    {
        $xml = self::baseline();
        $baseline = Feed::parse($xml);
        $renamed = Feed::parse(strtr($xml, ['xmlns:content=' => 'xmlns:body=', 'content:encoded' => 'body:encoded']));

        self::assertSame('content', self::contentSource($baseline)->prefix);
        self::assertSame('body', self::contentSource($renamed)->prefix);
        self::assertSame(self::CONTENT, $baseline->root->attribute('content', self::XMLNS)?->value);
        self::assertNull($renamed->root->attribute('content', self::XMLNS));
        self::assertSame(self::CONTENT, $renamed->root->attribute('body', self::XMLNS)?->value);
    }

    public function testMovingDeclarationChangesItsOwnerWithoutChangingExpandedName(): void
    {
        $xml = self::baseline();
        $baseline = Feed::parse($xml);
        $moved = Feed::parse(strtr($xml, [' ' . self::DECLARATION => '', '<channel>' => '<channel ' . self::DECLARATION . '>']));

        self::assertSame('content', self::contentSource($baseline)->prefix);
        self::assertSame('content', self::contentSource($moved)->prefix);
        self::assertSame(self::CONTENT, $baseline->root->attribute('content', self::XMLNS)?->value);
        self::assertNull($baseline->source->attribute('content', self::XMLNS));
        self::assertNull($moved->root->attribute('content', self::XMLNS));
        self::assertSame(self::CONTENT, $moved->source->attribute('content', self::XMLNS)?->value);
    }

    public function testDefaultNamespaceOnExtensionDoesNotApplyToItsUnprefixedAttribute(): void
    {
        $xml = self::baseline();
        $baseline = self::contentSource(Feed::parse($xml));
        $default = self::contentSource(Feed::parse(strtr($xml, [
            ' ' . self::DECLARATION => '',
            '<content:encoded ' => '<encoded xmlns="' . self::CONTENT . '" ',
            '</content:encoded>' => '</encoded>',
        ])));

        self::assertSame('content', $baseline->prefix);
        self::assertNull($baseline->attribute('xmlns', self::XMLNS));
        self::assertNull($default->prefix);
        self::assertSame(self::CONTENT, $default->attribute('xmlns', self::XMLNS)?->value);
        self::assertSame('html', $baseline->attribute('format')?->value);
        self::assertSame('html', $default->attribute('format')?->value);
    }

    public function testEntitySpellingsProduceTheSameObservableText(): void
    {
        $xml = self::baseline();
        $decimal = strtr($xml, ['&lt;' => '&#60;', '&amp;' => '&#38;', '&gt;' => '&#62;']);
        $hexadecimal = strtr($xml, ['&lt;' => '&#x3C;', '&amp;' => '&#x26;', '&gt;' => '&#x3E;']);

        foreach ([$xml, $decimal, $hexadecimal] as $spelling) {
            $part = self::contentPart(Feed::parse($spelling));
            self::assertSame(SourcePartKind::Text, $part->kind);
            self::assertSame('<p>Tea & cake</p>', $part->value);
        }
    }

    public function testCdataChangesPartKindButNotTheDecodedTextOrInterpretation(): void
    {
        $xml = self::baseline();
        $escaped = self::contentPart(Feed::parse($xml));
        $cdata = self::contentPart(Feed::parse(str_replace(
            self::ESCAPED_CONTENT,
            '<![CDATA[<p>Tea & cake</p>]]>',
            $xml,
        )));

        self::assertSame(SourcePartKind::Text, $escaped->kind);
        self::assertSame(SourcePartKind::Cdata, $cdata->kind);
        self::assertSame('<p>Tea & cake</p>', $escaped->value);
        self::assertSame($escaped->value, $cdata->value);
    }

    public function testEncodingChangesBytesWithoutChangingDecodedSource(): void
    {
        $utf8 = self::baseline();
        // ISO-8859-15 assigns E9 to é and A4 to € (A4 is ¤ in ISO-8859-1).
        $latin9 = strtr($utf8, ['encoding="UTF-8"' => 'encoding="ISO-8859-15"', 'é' => "\xE9", '€' => "\xA4"]);

        foreach ([$utf8, "\xEF\xBB\xBF" . $utf8, $latin9] as $xml) {
            $feed = Feed::parse($xml);
            $title = $feed->source->elements('title')[0];
            self::assertSame('Café & €', $feed->title->raw);
            self::assertSame('Café & €', $feed->title->value);
            self::assertSame('Café & €', $title->text());
            self::assertSame('/*[1]/*[1]/*[1]', $title->location->path);
            self::assertSame(SourcePartKind::Text, self::contentPart($feed)->kind);
        }
    }

    public function testUnrelatedExtensionIsVisibleAndShiftsPathsWithoutSupplyingFields(): void
    {
        $xml = self::baseline();
        $baseline = Feed::parse($xml);
        $extra = Feed::parse(str_replace('<content:encoded ', '<other:encoded xmlns:other="urn:other">'
            . '<item><title>Not an entry</title></item><description>Not the summary</description>'
            . '</other:encoded><content:encoded ', $xml));

        self::assertSame('/*[1]/*[1]/*[4]/*[3]', self::contentSource($baseline)->location->path);
        self::assertSame('/*[1]/*[1]/*[4]/*[4]', self::contentSource($extra)->location->path);
        $baselineItem = iterator_to_array($baseline->items)[0];
        $extraItem = iterator_to_array($extra->items)[0];
        self::assertSame([], $baselineItem->source->elements('encoded', 'urn:other'));
        $extension = $extraItem->source->elements('encoded', 'urn:other')[0];
        self::assertSame('Not an entry', $extension->elements('item')[0]->elements('title')[0]->text());
        self::assertSame('Not the summary', $extension->elements('description')[0]->text());
    }

    public function testDefaultTimezoneDoesNotSupplyAnOffsetOrAlterSource(): void
    {
        $xml = self::baseline();
        $original = date_default_timezone_get();
        try {
            foreach (['UTC', 'Pacific/Auckland'] as $timezone) {
                date_default_timezone_set($timezone);
                [$prices, $schedule] = iterator_to_array(Feed::parse($xml)->items);
                self::assertSame('2026-11-23T10:05:00+12:45', $prices->publishedAt->value?->format(DATE_ATOM));
                self::assertSame('23 Nov 2026 10:05 +1245', $prices->source->elements('pubDate')[0]->text());
                self::assertSame('23 Nov 2026 10:05 +1245', $prices->publishedAt->raw);

                $source = $schedule->source->elements('pubDate')[0];
                self::assertSame(' 23 Nov 2026 10:05 ', $source->text());
                self::assertSame($source->text(), $schedule->publishedAt->raw);
                self::assertSame(Validity::Ambiguous, $schedule->publishedAt->validity);
                self::assertNull($schedule->publishedAt->value);
                self::assertSame(['date.missing-zone'], array_column($schedule->publishedAt->issues, 'code'));
                self::assertSame('/*[1]/*[1]/*[5]/*[2]', $schedule->publishedAt->issues[0]->location->path);
            }
        } finally {
            date_default_timezone_set($original);
        }
    }

    public function testInterleavedTraversalCreatesFreshModelsWithoutChangingSourceOrIssueScope(): void
    {
        $feed = Feed::parse(self::baseline());
        $waiting = new IteratorIterator($feed->items->getIterator());
        $waiting->rewind();
        $first = $waiting->current();
        self::assertSame(0, $waiting->key());

        $complete = iterator_to_array($feed->items);
        self::assertSame([0, 1], array_keys($complete));
        self::assertSame(['Prices', 'Schedule'], array_map(static fn (Item $item) => $item->title->value, $complete));
        self::assertSame($first, $waiting->current());
        self::assertNotSame($first, $complete[0]);
        self::assertSame($first->source->location->path, $complete[0]->source->location->path);
        self::assertSame('<p>Tea & cake</p>', $first->content->value);
        self::assertSame($first->content->value, $complete[0]->content->value);

        $waiting->next();
        $second = $waiting->current();
        self::assertSame(1, $waiting->key());
        self::assertNotSame($second, $complete[1]);
        self::assertSame($second->source->location->path, $complete[1]->source->location->path);
        self::assertSame(['date.missing-zone'], array_column($second->publishedAt->issues, 'code'));
        self::assertSame($second->publishedAt->issues[0]->location->path, $complete[1]->publishedAt->issues[0]->location->path);
        $waiting->next();
        self::assertFalse($waiting->valid());
        self::assertSame([], $feed->issues);
    }

    private static function contentSource(Feed $feed): SourceElement
    {
        $items = iterator_to_array($feed->items);
        self::assertSame(['Prices', 'Schedule'], array_map(static fn (Item $item) => $item->title->value, $items));
        self::assertSame('Today & tomorrow', $items[0]->description->value);
        self::assertSame('<p>Tea & cake</p>', $items[0]->content->raw);
        self::assertSame('<p>Tea & cake</p>', $items[0]->content->value);
        self::assertSame(Validity::Valid, $items[0]->content->validity);
        self::assertSame([], $items[0]->content->issues);
        self::assertSame(Validity::Absent, $items[1]->content->validity);

        $element = $items[0]->source->elements('encoded', self::CONTENT)[0];
        self::assertSame('<p>Tea & cake</p>', $element->text());

        return $element;
    }

    private static function contentPart(Feed $feed): SourcePart
    {
        $part = self::contentSource($feed)->children()[0];
        self::assertInstanceOf(SourcePart::class, $part);

        return $part;
    }

    private static function baseline(): string
    {
        $xml = file_get_contents(__DIR__ . '/fixtures/regressions/interpretation/metamorphic-baseline.xml');
        if ($xml === false) {
            throw new \RuntimeException('Cannot read metamorphic baseline fixture.');
        }

        return $xml;
    }
}
