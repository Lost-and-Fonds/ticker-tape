<?php

declare(strict_types=1);

namespace TickerTape\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TickerTape\Feed;
use TickerTape\Item;
use TickerTape\ParseException;
use TickerTape\Severity;
use TickerTape\SourcePart;
use TickerTape\SourcePartKind;
use TickerTape\Validity;

final class RegressionTest extends TestCase
{
    public function testSourcePrefixDoesNotImplyAnRssSourceElement(): void
    {
        $feed = Feed::parse(self::fixture('fidelity/source-prefix-collision'));
        [$draft, $reprint] = iterator_to_array($feed->items);
        $namespace = 'http://source.scripting.com/';

        self::assertSame(['Draft', 'Reprint'], [$draft->title->value, $reprint->title->value]);
        self::assertSame([], $draft->source->elements('source'));
        self::assertSame('## Draft', $draft->source->elements('markdown', $namespace)[0]->text());
        self::assertSame('## Reprint', $reprint->source->elements('markdown', $namespace)[0]->text());
        $origins = $reprint->source->elements('source');
        self::assertCount(1, $origins);
        self::assertSame('Archive', $origins[0]->text());
        self::assertSame('https://archive.example/feed', $origins[0]->attribute('url')?->value);
    }

    public function testOnlyTheContentModuleCanSupplyTypedContent(): void
    {
        $feed = Feed::parse(self::fixture('interpretation/encoded-namespace-lookalikes'));
        $items = iterator_to_array($feed->items);
        self::assertSame(['Loose element', 'Foreign element'], array_map(
            static fn (Item $item) => $item->title->value,
            $items,
        ));

        foreach ($items as $item) {
            self::assertSame(Validity::Absent, $item->content->validity);
            self::assertNull($item->content->raw);
            self::assertNull($item->content->value);
        }
        self::assertSame('Local draft', $items[0]->source->elements('encoded')[0]->text());
        $foreign = $items[1]->source->elements('encoded', 'urn:example:unrelated')[0];
        self::assertSame('content', $foreign->prefix);
        self::assertSame('Foreign draft', $foreign->text());
    }

    public function testCloudChildrenRemainSourceWithoutInterruptingOrAddingItems(): void
    {
        $feed = Feed::parse(self::fixture('fidelity/cloud-with-nested-item'));
        self::assertSame(['Before', 'After'], array_map(
            static fn (Item $item) => $item->title->value,
            iterator_to_array($feed->items),
        ));
        $cloud = $feed->source->elements('cloud')[0];
        self::assertSame('notify.example', $cloud->attribute('domain')?->value);
        self::assertSame('Nested, not an entry', $cloud->elements('item')[0]->elements('title')[0]->text());
    }

    public function testPodcastItemsAndEnclosureDeclarationsKeepTheirOrderAndIdentity(): void
    {
        $feed = Feed::parse(self::fixture('fidelity/podcast-declarations'));
        $items = iterator_to_array($feed->items);
        self::assertSame(['007', 'Written addendum'], array_map(static fn (Item $item) => $item->title->value, $items));
        self::assertSame(['0012', '0012'], array_map(static fn (Item $item) => $item->guid->value, $items));
        [$recording, $addendum] = $items;
        self::assertSame('007', $recording->title->raw);
        self::assertSame('0', $recording->description->raw);
        self::assertSame('0', $recording->description->value);
        self::assertSame('0012', $recording->guid->raw);
        self::assertSame([], $addendum->enclosures);

        self::assertSame([
            ['https://recordings.example/map.png', 'image/png', 31],
            ['https://recordings.example/walk.ogg', 'audio/ogg', 42],
            ['https://recordings.example/walk.ogg', 'audio/ogg', 42],
        ], array_map(
            static fn ($enclosure) => [$enclosure->url->value, $enclosure->type->value, $enclosure->length->value],
            $recording->enclosures,
        ));
        self::assertSame(
            ['/*[1]/*[1]/*[4]/*[4]', '/*[1]/*[1]/*[4]/*[5]', '/*[1]/*[1]/*[4]/*[6]'],
            array_map(static fn ($enclosure) => $enclosure->source->location->path, $recording->enclosures),
        );
    }

    public function testPodcastExtensionsRetainTextAttributesAndAbsences(): void
    {
        $feed = Feed::parse(self::fixture('fidelity/podcast-declarations'));
        $episode = iterator_to_array($feed->items)[0]->source;
        $itunes = 'http://www.itunes.com/dtds/podcast-1.0.dtd';
        $podcast = 'https://podcastindex.org/namespace/1.0';

        self::assertSame('not measured', $episode->elements('duration', $itunes)[0]->text());
        self::assertSame([], $feed->source->elements('type', $itunes));
        self::assertSame([], $episode->elements('episodeType', $itunes));

        $soundbite = $episode->elements('soundbite', $podcast)[0];
        self::assertSame('0', $soundbite->attribute('startTime')?->value);
        self::assertSame('2.5', $soundbite->attribute('duration')?->value);
        self::assertSame('Footsteps', $soundbite->text());

        $transcripts = $episode->elements('transcript', $podcast);
        self::assertSame(['alternate', 'captions', null], array_map(
            static fn ($transcript) => $transcript->attribute('rel')?->value,
            $transcripts,
        ));
        self::assertSame(['indoors', 'outdoors'], array_map(
            static fn ($note) => $note->text(),
            $episode->elements('fieldNote', $podcast),
        ));
    }

    public function testDescriptionDecodingStopsAtTheXmlBoundary(): void
    {
        $feed = Feed::parse(self::fixture('fidelity/description-boundaries'));
        [$escaped, $cdata] = iterator_to_array($feed->items);

        self::assertSame('<![CDATA[unwrapped?]]>', $escaped->description->raw);
        self::assertSame('<![CDATA[unwrapped?]]>', $escaped->description->value);
        $text = $escaped->source->elements('description')[0]->children()[0];
        self::assertInstanceOf(SourcePart::class, $text);
        self::assertSame(SourcePartKind::Text, $text->kind);

        $markup = '<a href="../entry?x=1&y=2">&amp; &#x41; &nbsp;</a>';
        self::assertSame($markup, $cdata->description->raw);
        self::assertSame($markup, $cdata->description->value);
        $part = $cdata->source->elements('description')[0]->children()[0];
        self::assertInstanceOf(SourcePart::class, $part);
        self::assertSame(SourcePartKind::Cdata, $part->kind);
        self::assertSame($markup, $part->value);
    }

    public function testCdataItemLinksAreNotRewrittenOrResolvedAgainstXmlBase(): void
    {
        $feed = Feed::parse(self::fixture('interpretation/relative-link-with-base'));
        [$relative, $absolute] = iterator_to_array($feed->items);
        $link = $relative->source->elements('link')[0];

        self::assertSame('https://journal.example/sections/', $feed->root
            ->attribute('base', 'http://www.w3.org/XML/1998/namespace')?->value);
        self::assertSame('../notes?sort=old&limit=2', $relative->link->raw);
        self::assertSame($relative->link->raw, $link->text());
        self::assertSame(Validity::Invalid, $relative->link->validity);
        self::assertNull($relative->link->value);
        self::assertSame(['uri.invalid-syntax'], array_column($relative->link->issues, 'code'));
        self::assertSame($link->location->path, $relative->link->issues[0]->location->path);
        self::assertSame('https://archives.example/notes?sort=old&limit=2', $absolute->link->raw);
        self::assertSame($absolute->link->raw, $absolute->link->value);
    }

    public function testAuthorAndCreatorStayIndependentAndUninterpreted(): void
    {
        $feed = Feed::parse(self::fixture('fidelity/author-and-creator'));
        [$illustrated, $update] = iterator_to_array($feed->items);
        $dc = 'http://purl.org/dc/elements/1.1/';

        self::assertSame('Rae Finch <rae@example.test>', $illustrated->source->elements('author')[0]->text());
        self::assertSame('Ink & Reed (studio)', $illustrated->source->elements('creator', $dc)[0]->text());
        self::assertSame([], $update->source->elements('author'));
        self::assertSame('@papertrail', $update->source->elements('creator', $dc)[0]->text());
    }

    /** @return iterable<string, array{string, int}> */
    public static function malformedDocuments(): iterable
    {
        yield 'R01 duplicate namespace' => [self::fixture('rejection/duplicate-namespace'), 1];
        yield 'R02 duplicate GUID attribute' => [self::fixture('rejection/duplicate-guid-attribute'), 3];
        yield 'R03 bare ampersand' => [self::fixture('rejection/bare-ampersand'), 3];
        yield 'R04 late XML declaration' => [self::fixture('rejection/late-xml-declaration'), 2];
        yield 'R05 invalid control character' => ["<rss version=\"2.0\"><channel>\n<title>One\x01Two</title>\n</channel></rss>", 2];
        yield 'R06 undefined HTML entity' => [self::fixture('rejection/undefined-html-entity'), 3];
        yield 'R07 trailing HTML' => [self::fixture('rejection/trailing-html'), 4];
        yield 'R07 concatenated documents' => [self::fixture('rejection/concatenated-documents'), 4];
    }

    #[DataProvider('malformedDocuments')]
    public function testRejectsWholeDocumentWithSyntaxLocation(string $xml, int $line): void
    {
        try {
            Feed::parse($xml);
            self::fail('Expected a ParseException before any feed is returned.');
        } catch (ParseException $failure) {
            $first = $failure->issues[0];
            self::assertSame('xml.malformed', $first->code);
            self::assertSame(Severity::Error, $first->severity);
            self::assertSame($line, $first->location->line);
            self::assertGreaterThan(0, $first->location->column ?? 0);
        }
    }

    private static function fixture(string $name): string
    {
        $xml = file_get_contents(__DIR__ . '/fixtures/regressions/' . $name . '.xml');
        if ($xml === false) {
            throw new \RuntimeException("Cannot read regression fixture: $name");
        }

        return $xml;
    }
}
