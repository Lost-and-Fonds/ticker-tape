<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use TickerTape\Feed;

$xml = '<rss version="2.0"><channel>'
    . str_repeat('<item><title>a</title><description/></item>', 24_999)
    . '</channel></rss>';
$started = hrtime(true);
$feed = Feed::parse($xml);
$parseEnd = hrtime(true);
$parsedUsage = getrusage();
$count = 0;
foreach ($feed->items as $item) {
    if ($item->title->value !== 'a') {
        throw new RuntimeException('The item title did not parse.');
    }
    ++$count;
}
$usage = getrusage();
if ($count !== 24_999 || $parsedUsage === false || $usage === false) {
    throw new RuntimeException('The memory check could not complete.');
}
printf(
    "PHP %s, libxml %s, parsed in %.3f s at %d KiB peak RSS, iterated in %.3f s at %d KiB peak RSS\n",
    PHP_VERSION,
    LIBXML_LOADED_VERSION,
    ($parseEnd - $started) / 1e9,
    $parsedUsage['ru_maxrss'],
    (hrtime(true) - $parseEnd) / 1e9,
    $usage['ru_maxrss'],
);
