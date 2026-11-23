# Ticker Tape

**Read faithfully. Write correctly.**

Ticker Tape is a proposed framework-independent PHP library for reading and writing RSS and Atom feeds.

Its defining principle is to keep **source data, interpretation and uncertainty separate**. The reader exposes publisher-supplied values as observations (`raw`, `value`, `validity`, `issues`), preserves unknown and repeated data, and reports anomalies without fabricating facts. A future writer will emit conforming feeds from explicit application data. Transformation and repair policy belong to applications, not Ticker Tape.

## Status

**Design stage — no implementation yet.** Version 0.1 is planned as an RSS 2.0 reader-first release.

See [the v0.1 design contract](docs/CONTRACT-v0.1.md) for the intended public API, semantics, scope, and acceptance criteria. That document is a design baseline for planning, not a claim that code exists.

## Intended API

```php
use TickerTape\Feed;

$feed = Feed::parse($xml);

echo $feed->title->value;

foreach ($feed->items as $item) {
    echo $item->title->value;
    // Every observed field also has ->raw, ->validity and ->issues.
}
```

The `items` property is intended to be repeatable and lazily iterable (backed by `IteratorAggregate`), without promising streaming XML memory use.

## Relationship to Stashd

Ticker Tape is standalone and is **not** a Stashd plugin. Stashd can choose how to interpret, acquire, preserve and republish content; Ticker Tape's job is accurate feed IO.

No repository code or package release is implied by this README.
