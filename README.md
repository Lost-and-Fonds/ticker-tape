# Ticker Tape

**Read faithfully. Write correctly.**

Ticker Tape is a standalone PHP library for reading RSS 2.0. It keeps publisher-supplied data, interpretation and uncertainty separate. The [v0.1 contract](docs/CONTRACT-v0.1.md) defines the supported fields and behavior.

```php
use TickerTape\Feed;
use TickerTape\ParseException;

try {
    $feed = Feed::parse($xml);
} catch (ParseException $failure) {
    echo $failure->issues[0]->code;
    return;
}

echo $feed->title->value ?? '(untitled feed)';

foreach ($feed->items as $item) {
    echo $item->title->value ?? '(untitled item)';
    if ($item->publishedAt->isValid()) {
        echo $item->publishedAt->value->format(DATE_ATOM);
    }
}
```

Every interpreted field has `raw`, `value`, `validity`, and `issues`. The `isValid()` method also narrows the nullable value in PHPStan. Iterate `$feed->items` as often as needed. XML loads once and each traversal interprets items on demand.

Inspect repeated scalar fields and extensions through the read-only source view. For example, `$item->source->elements('guid')` returns every direct RSS GUID occurrence. Pass the namespace URI as the second argument when looking up an extension.

Parsing uses supplied XML bytes. URI observations describe syntax, and returned publisher strings require the caller’s own rendering and transport policies.

## Development

Requires PHP 8.3 or later with DOM, XMLReader and a security-patched libxml ≥2.9.14. Development checks run with `composer test` and `composer analyse`.

GitHub Actions validates Composer and runs PHPUnit, PHPStan and the memory check on both the minimum PHP 8.3 / libxml 2.9.14 lane and PHP 8.5 with `LIBXML_NO_XXE`. Both containers use an isolated network with loopback available for the XML canary. To reproduce the release-blocking minimum lane locally, run from the repository root:

```sh
composer install
docker run --rm --network none \
  --volume "$PWD:/app:ro" --workdir /app \
  php:8.3-cli-bookworm sh tests/check-platform.sh minimum
```

For the modern lane, use `php:8.5-cli-alpine` and pass `modern`. Podman can run the same commands.

Atom reading and feed writing are future capabilities.
