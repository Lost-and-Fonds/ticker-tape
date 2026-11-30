# Changelog

## v0.1.0 — initial release

- RSS 2.0 reader with a framework-independent `Feed::parse(string $xml): Feed` entry point.
- Typed observations that distinguish raw XML-decoded source text, interpreted values, validity, and structured diagnostics.
- Repeatable, lazily materialised item traversal; the XML document itself is loaded into memory.
- Common RSS channel and item fields, categories, enclosure declarations, and Content Module data independent of descriptions.
- Read-only source views preserving repeated elements, unknown extensions, namespace identity, attributes, and mixed content.
- Strict interpretation of dates and absolute URIs without inventing missing facts or applying transport policy.
- Bounded XML preflight, rejection of DTDs and external entities, and no implicit network access.
- Offline historical regression corpus and metamorphic tests.

Requires PHP 8.3 or later within the supported PHP 8 series, DOM, XMLReader, and security-patched libxml 2.9.14 or newer.

Atom support, feed writing, fetching, repair, transformation, and typed podcast-specific metadata are outside this initial release. See the [v0.1 contract](docs/CONTRACT-v0.1.md) for the precise scope.
