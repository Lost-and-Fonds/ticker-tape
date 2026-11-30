<?php

declare(strict_types=1);

namespace TickerTape\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TickerTape\Feed;
use TickerTape\Validity;

final class FieldTest extends TestCase
{
    public function testPreservesPublisherIdentityAndKeepsContentAndDescriptionSeparate(): void
    {
        $feed = Feed::parse(<<<'XML'
            <rss version="2.0" xmlns:c="http://purl.org/rss/1.0/modules/content/" xmlns:m="urn:test">
                <channel>
                    <title>Channel</title><link>https://example.test/</link><description>About</description>
                    <language>en-NZ</language><category domain="urn:topic">A</category><category>A</category>
                    <item>
                        <description>Summary &amp; details</description><c:encoded><![CDATA[<p>Full</p>]]></c:encoded>
                        <m:extra m:label="one"/><m:extra m:label="two"/>
                    </item>
                    <item><description><p>Markup</p></description><guid>local-id</guid></item>
                    <item><title>With ID</title><guid isPermaLink="false">id42</guid></item>
                </channel>
            </rss>
            XML);
        self::assertSame('en-NZ', $feed->language->value);
        self::assertSame('urn:topic', $feed->categories[0]->domain->value);
        self::assertSame('A', $feed->categories[1]->name->value);
        self::assertSame(Validity::Absent, $feed->categories[1]->domain->validity);

        [$first, $second, $third] = iterator_to_array($feed->items);
        self::assertSame('Summary & details', $first->description->value);
        self::assertSame('<p>Full</p>', $first->content->value);
        self::assertSame(Validity::Absent, $first->guid->validity);
        self::assertNull($first->guid->value);
        $extensions = $first->source->elements('extra', 'urn:test');
        self::assertSame('one', $extensions[0]->attribute('label', 'urn:test')?->value);
        self::assertSame('two', $extensions[1]->attribute('label', 'urn:test')?->value);

        self::assertSame(Validity::Unsupported, $second->description->validity);
        self::assertSame('Markup', $second->description->raw);
        self::assertNull($second->description->value);
        $description = $second->source->elements('description')[0];
        self::assertSame('Markup', $description->elements('p')[0]->text());
        self::assertSame(['field.element-content'], array_column($second->description->issues, 'code'));
        self::assertSame($description->location->path, $second->description->issues[0]->location->path);
        self::assertSame('local-id', $second->guid->value);
        self::assertSame('guid.permalink-url', $second->guid->issues[0]->code);
        self::assertSame(Validity::Absent, $second->guidIsPermaLink->validity);

        self::assertTrue($third->guidIsPermaLink->isValid());
        self::assertFalse($third->guidIsPermaLink->value);
        self::assertSame([], $third->guid->issues);
    }

    /** @return iterable<string, array{string, Validity, list<int>}> */
    public static function duplicateGuidCases(): iterable
    {
        yield 'no flags' => ['<guid>urn:a</guid><guid>urn:b</guid>', Validity::Absent, []];
        yield 'one flag' => ['<guid>urn:a</guid><guid isPermaLink="true">urn:b</guid>', Validity::Ambiguous, [3]];
        yield 'two flags' => [
            '<guid isPermaLink="false">urn:a</guid><guid isPermaLink="true">urn:b</guid>',
            Validity::Ambiguous, [2, 3],
        ];
    }

    /** @param list<int> $positions */
    #[DataProvider('duplicateGuidCases')]
    public function testPermalinkFlagsAcrossDuplicateGuids(string $xml, Validity $validity, array $positions): void
    {
        $item = iterator_to_array(self::withItem($xml)->items)[0];
        $flag = $item->guidIsPermaLink;

        self::assertSame(Validity::Ambiguous, $item->guid->validity);
        self::assertSame(['field.repeated', 'field.repeated'], array_column($item->guid->issues, 'code'));
        self::assertSame($validity, $flag->validity);
        self::assertNull($flag->raw);
        self::assertNull($flag->value);
        self::assertSame(array_fill(0, count($positions), 'guid.multiple-owners'), array_column($flag->issues, 'code'));
        self::assertSame(
            array_map(static fn (int $position) => "/*[1]/*[1]/*[1]/*[$position]/@*[1]", $positions),
            array_map(static fn ($issue) => $issue->location->path, $flag->issues),
        );
    }

    public function testObservesEnclosureClaimsIndependentlyAndInOrder(): void
    {
        $xml = '<enclosure url="magnet:?xt=urn:x" length="000" type="Audio/MPEG"/>'
            . '<enclosure url="/file.mp3" length="' . PHP_INT_MAX . '0" type="audio/mpeg; x=y"/>'
            . '<enclosure length="-1" type="audio/*"/>'
            . '<enclosure url="ftp://example.test/track" length="' . PHP_INT_MAX . '"/>';
        $enclosures = iterator_to_array(self::withItem($xml)->items)[0]->enclosures;

        self::assertCount(4, $enclosures);
        self::assertSame('magnet:?xt=urn:x', $enclosures[0]->url->value);
        self::assertSame(0, $enclosures[0]->length->value);
        self::assertSame('Audio/MPEG', $enclosures[0]->type->value);
        self::assertTrue($enclosures[0]->length->isValid());
        self::assertSame(Validity::Invalid, $enclosures[1]->url->validity);
        self::assertSame(Validity::Unsupported, $enclosures[1]->length->validity);
        self::assertSame('length.out-of-range', $enclosures[1]->length->issues[0]->code);
        self::assertSame(Validity::Unsupported, $enclosures[1]->type->validity);
        self::assertSame('field.required', $enclosures[2]->url->issues[0]->code);
        self::assertSame($enclosures[2]->source->location, $enclosures[2]->url->issues[0]->location);
        self::assertSame(Validity::Invalid, $enclosures[2]->length->validity);
        self::assertSame(Validity::Invalid, $enclosures[2]->type->validity);
        self::assertSame(PHP_INT_MAX, $enclosures[3]->length->value);
        self::assertSame(Validity::Absent, $enclosures[3]->type->validity);
    }

    /** @return iterable<string, array{string, Validity, ?string}> */
    public static function uriCases(): iterable
    {
        foreach ([
            'mailto:person@example.test', 'news:comp.lang.php', 'urn:isbn:9780000000000', 'file:///dev/null',
            'X-custom:a%2Fb', 'HtTp://user:pass@[::1]:8080/a?b?c#d', 'other://[v1.ab:c]/a',
            'https://example.test/a%20b', 'urn:a?b/c?d#f/g?h',
        ] as $uri) {
            yield $uri => [$uri, Validity::Valid, $uri];
        }

        foreach ([
            '//example.test/', 'relative/path', '1x:bad', 'http://[xyz]/', 'http://[::1]extra/',
            'http://[127.0.0.1]/', 'http://[v1.]/', 'http://example.test:a/', 'x://a@b@c',
            'x:%aa%gg', 'x:/trailing%', 'x:?q=hello world', 'x:fragment#one#two', 'x:[bracket]',
        ] as $uri) {
            yield $uri => [$uri, Validity::Invalid, null];
        }
        yield 'iri' => ['https://example.test/café', Validity::Unsupported, null];
        yield 'outer whitespace' => [" \thttps://example.test/ \n", Validity::Valid, 'https://example.test/'];
    }

    #[DataProvider('uriCases')]
    public function testUriSyntaxWithoutTransportPolicy(string $raw, Validity $validity, ?string $value): void
    {
        $feed = self::withItem('<link>' . self::escape($raw) . '</link>');
        $link = iterator_to_array($feed->items)[0]->link;

        self::assertSame($raw, $link->raw);
        self::assertSame($validity, $link->validity);
        self::assertSame($value, $link->value);
        self::assertSame($validity === Validity::Valid, $link->isValid());
    }

    /** @return iterable<string, array{string, Validity, ?string, list<string>}> */
    public static function dateCases(): iterable
    {
        yield 'weekday mismatch' => ['Tue, 23 Nov 2026 10:05:09 GMT', Validity::Valid,
            '2026-11-23T10:05:09+00:00', ['date.weekday-mismatch']];
        yield 'numeric offset' => ['Mon, 23 Nov 2026 10:05:09 +1245', Validity::Valid,
            '2026-11-23T10:05:09+12:45', []];
        yield 'numeric offset upper bound' => ['23 Nov 2026 10:05 +2359', Validity::Valid,
            '2026-11-23T10:05:00+23:59', []];
        yield 'case and omitted seconds' => ['23 nov 2026 10:05 edt', Validity::Valid,
            '2026-11-23T10:05:00-04:00', []];
        yield 'military' => ['23 Nov 2026 10:05 A', Validity::Valid,
            '2026-11-23T10:05:00-01:00', ['date.military-zone']];
        yield 'unknown local offset' => ['23 Nov 2026 10:05 -0000', Validity::Valid,
            '2026-11-23T10:05:00+00:00', ['date.unknown-local-offset']];
        yield 'short year 49' => ['1 Jan 49 10:00 UT', Validity::Valid, '2049-01-01T10:00:00+00:00', ['date.two-digit-year']];
        yield 'short year 50' => ['1 Jan 50 10:00 Z', Validity::Valid, '1950-01-01T10:00:00+00:00', ['date.two-digit-year']];
        yield 'leap year' => ['29 Feb 2000 10:00 UTC', Validity::Valid, '2000-02-29T10:00:00+00:00', []];
        yield 'not a leap year' => ['29 Feb 1900 10:00 UT', Validity::Invalid, null, ['date.invalid-calendar-date']];
        yield 'no calendar rollover' => ['Tue, 32 Nov 2026 10:00:00 GMT', Validity::Invalid, null, ['date.invalid-calendar-date']];
        yield 'calendar check before zone' => ['32 Nov 2026 10:00', Validity::Invalid, null, ['date.invalid-calendar-date']];
        yield 'invalid clock' => ['23 Nov 2026 24:00 GMT', Validity::Invalid, null, ['date.invalid-time']];
        yield 'invalid second' => ['23 Nov 2026 10:00:60 GMT', Validity::Invalid, null, ['date.invalid-time']];
        yield 'bad offset' => ['23 Nov 2026 10:00 +1260', Validity::Invalid, null, ['date.invalid-zone']];
        yield 'no zone' => ['23 Nov 2026 10:00', Validity::Ambiguous, null, ['date.missing-zone']];
        yield 'unknown zone' => ['23 Nov 2026 10:00 J', Validity::Unsupported, null, ['date.unsupported-zone']];
        yield 'IANA zone' => ['23 Nov 2026 10:00 Pacific/Auckland', Validity::Unsupported, null, ['date.unsupported-zone']];
        yield 'ISO' => ['2026-11-23T10:00:00Z', Validity::Unsupported, null, ['date.unsupported-format']];
        yield 'comment' => ['23 Nov 2026 10:00 GMT(an RFC comment)', Validity::Unsupported, null, ['date.unsupported-format']];
        yield 'nested comment' => ['Mon (a (comment)), 23 Nov 2026 10:00 GMT', Validity::Unsupported, null, ['date.unsupported-format']];
        yield 'malformed' => ['Monday lunchtime', Validity::Invalid, null, ['date.invalid-syntax']];
    }

    /** @param list<string> $codes */
    #[DataProvider('dateCases')]
    public function testDateInterpretation(string $raw, Validity $validity, ?string $value, array $codes): void
    {
        $date = iterator_to_array(self::withItem('<pubDate>' . self::escape($raw) . '</pubDate>')->items)[0]->publishedAt;
        self::assertSame($raw, $date->raw);
        self::assertSame($validity, $date->validity);
        self::assertSame($value, $date->value?->format(DATE_ATOM));
        self::assertSame($codes, array_column($date->issues, 'code'));
        foreach ($date->issues as $issue) {
            self::assertSame('/*[1]/*[1]/*[1]/*[2]', $issue->location->path);
        }
    }

    public function testChannelDatesIgnoreLocalTimezone(): void
    {
        $old = date_default_timezone_get();
        try {
            date_default_timezone_set('Pacific/Auckland');
            $feed = Feed::parse('<rss version="2.0"><channel><pubDate>23 Nov 2026 10:05 GMT</pubDate>'
                . '<lastBuildDate>23 Nov 2026 11:05 +0100</lastBuildDate></channel></rss>');
            self::assertSame('2026-11-23T10:05:00+00:00', $feed->publishedAt->value?->format(DATE_ATOM));
            self::assertSame($feed->publishedAt->value->getTimestamp(), $feed->lastBuiltAt->value?->getTimestamp());
            self::assertSame('field.required', $feed->link->issues[0]->code);
        } finally {
            date_default_timezone_set($old);
        }
    }

    private static function withItem(string $content): Feed
    {
        return Feed::parse('<rss version="2.0"><channel><item><title>Example</title>'
            . $content . '</item></channel></rss>');
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
