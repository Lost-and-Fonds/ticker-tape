<?php

declare(strict_types=1);

namespace TickerTape;

use IteratorAggregate;
use TickerTape\Internal\RssReader;
use Traversable;

/** @implements IteratorAggregate<int, Item> */
final readonly class ItemCollection implements IteratorAggregate
{
    /** @internal */
    public function __construct(private SourceElement $channel) {}

    /** @return Traversable<int, Item> */
    public function getIterator(): Traversable
    {
        foreach ($this->channel->childElements('item') as $child) {
            yield RssReader::item($child);
        }
    }
}
