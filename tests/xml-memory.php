<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use TickerTape\Internal\XmlLoader;

$xml = '<r>' . str_repeat('<x a="a">b</x>', 33_333) . '</r>';
$started = hrtime(true);
$root = XmlLoader::load($xml);
if ($root->localName !== 'r') {
    throw new RuntimeException('The near-limit document did not parse.');
}
printf(
    "PHP %s, libxml %s, elapsed %.3f s, peak RSS %d KiB\n",
    PHP_VERSION,
    LIBXML_LOADED_VERSION,
    (hrtime(true) - $started) / 1e9,
    getrusage()['ru_maxrss'],
);
