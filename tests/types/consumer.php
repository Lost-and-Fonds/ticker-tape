<?php

declare(strict_types=1);

namespace TickerTape\Tests\Types;

use TickerTape\Feed;
use TickerTape\Validity;

use function PHPStan\Testing\assertType;

function describeFeed(string $xml): void
{
    $feed = Feed::parse($xml);
    assertType('string|null', $feed->title->value);

    foreach ($feed->items as $item) {
        $date = $item->publishedAt;
        assertType('DateTimeImmutable|null', $date->value);
        if ($date->validity === Validity::Valid) {
            assertType('DateTimeImmutable|null', $date->value);
        }
        if ($date->isValid()) {
            assertType('DateTimeImmutable', $date->value);
            echo $date->value->format(DATE_ATOM);
        } else {
            assertType('null', $date->value);
        }

        assertType('bool|null', $item->guidIsPermaLink->value);
        if ($item->guidIsPermaLink->isValid()) {
            assertType('bool', $item->guidIsPermaLink->value);
        }
    }
}
