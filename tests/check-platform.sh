#!/bin/sh

set -eu

php -r '
    printf("PHP %s, libxml %s\n", PHP_VERSION, LIBXML_LOADED_VERSION);
    $matches = match ($argv[1]) {
        "minimum" => PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 3 && LIBXML_LOADED_VERSION === "20914",
        "modern" => PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 5 && defined("LIBXML_NO_XXE"),
        default => false,
    };
    if (!$matches) {
        fwrite(STDERR, "The runtime does not match the requested test lane.\n");
        exit(1);
    }
' "$1"

timeout 60 php vendor/bin/phpunit --do-not-cache-result tests
timeout 120 php vendor/bin/phpstan analyse --memory-limit=512M --debug --no-progress
timeout 30 php tests/xml-memory.php
