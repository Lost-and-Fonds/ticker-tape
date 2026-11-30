# Ticker Tape — v0.1 Design Contract

**Status:** approved v0.1 implementation contract
**Date:** 23 November 2026 (NZDT)  
**Mission:** **Read faithfully. Write correctly.**

## 1. Purpose and product boundary

Ticker Tape is a standalone, framework-independent PHP library for reading syndicated feeds and, eventually, writing them.

A reader describes **what the publisher supplied**, **what the library can interpret**, and **what remains uncertain**. It must not silently invent facts or obscure evidence by normalising an irregular feed into an apparently perfect one.

A writer expresses **what an application intends** as a conforming feed, rejecting unsupported or incomplete output instead of inventing required values.

**Feed-to-feed transformation is not Ticker Tape's responsibility.** An application such as Stashd decides what to preserve, trust, deduplicate, repair, omit, enrich, download or republish. Ticker Tape does not automatically fetch feed URLs or enclosure media.

The goal is an approachable public API, not a framework of interchangeable parser factories.

## 2. Release sequence

- **v0.1:** RSS 2.0 reader, including useful well-known extensions, generic unknown-extension access, observed-value semantics, structured diagnostics, and tests.
- **Later:** Atom reader and RSS/Atom writer(s). Their semantics should inform design but should not block v0.1.
- **Not in v0.1:** fetchers, pollers, feed aggregation, Stashd integration, caching, media download, ffprobe, enclosures inspection, transformation or repair policies.

Do not reuse the experimental DOM/XPath reader as implementation scaffolding. Treat prior comparisons and fixture results as background research only; implement against this public contract from a clean start.

## 3. Top-level API — design target

The intended interface should read like this:

```php
use TickerTape\Feed;

$feed = Feed::parse($xml); // Caller supplies XML bytes/text.

echo $feed->title->value;
echo $feed->title->raw;

foreach ($feed->items as $item) {
    echo $item->title->value;

    if ($item->publishedAt->isValid()) {
        echo $item->publishedAt->value->format(DATE_ATOM);
    } else {
        echo $item->publishedAt->raw ?? '(no date provided)';
    }

    foreach ($item->enclosures as $enclosure) {
        echo $enclosure->url->value;
        echo $enclosure->length->value; // bytes, if interpretable
        echo $enclosure->type->value;   // declared media type
    }
}

// Feed-level diagnostics; item-level issues live with each item.
foreach ($feed->issues as $issue) {
    echo $issue->code . ': ' . $issue->message;
}
```

The example defines the supported entry point and property-based API. Do not turn the entry point into a manager/factory/service-container API.

### Public types

All types are in `TickerTape`. Model and source classes are final and readonly. Library-created objects expose these properties and methods:

| Class | Public API |
| --- | --- |
| `Feed` | `static parse(string $xml): Feed`. `ObservedValue<string>` properties `title`, `description`, `link`, `language`. `ObservedValue<DateTimeImmutable>` properties `publishedAt`, `lastBuiltAt`. `ItemCollection $items`, `list<Category> $categories`, `list<Issue> $issues`, `SourceElement $source` (channel), `SourceElement $root` (RSS root). |
| `Item` | `ObservedValue<string>` properties `title`, `description`, `link`, `guid`, `content`. `ObservedValue<bool> $guidIsPermaLink`, `ObservedValue<DateTimeImmutable> $publishedAt`, `list<Enclosure> $enclosures`, `list<Category> $categories`, `list<Issue> $issues`, `SourceElement $source`. |
| `Enclosure` | `ObservedValue<string> $url, $type`, `ObservedValue<int> $length`, `SourceElement $source`. |
| `Category` | `ObservedValue<string> $name, $domain`, `SourceElement $source`. |
| `ItemCollection` | `IteratorAggregate<int, Item>`. `getIterator(): Traversable` yields fresh items with zero-based keys on each traversal. |
| `Issue` | `string $code`, `Severity $severity`, `string $message`, `SourceLocation $location`. `Severity` has `Info`, `Warning`, and `Error` cases. |
| `SourceLocation` | `?string $path`, `?int $line`, `?int $column`. |
| `ParseException` | Final `RuntimeException` with a readonly `non-empty-list<Issue> $issues`. The first code identifies the failure. |

Each traversal, including partial or interleaved traversals, is independent. The XML document is loaded before parse returns. Item interpretation happens as iteration reaches each item. The library retains the source and does not cache item models.

## 4. `ObservedValue<T>` — essential semantics

Each semantically interpreted field exposes:

```php
/** @template T */
final readonly class ObservedValue
{
    /** @param T|null $value
     *  @param list<Issue> $issues
     */
    public function __construct(
        public ?string $raw,
        public mixed $value,
        public Validity $validity,
        public array $issues = [],
    ) {}
}
```

The constructor enforces that the value is non-null exactly when validity is `Valid`. Each modeled property declares its concrete PHPDoc generic. `isValid(): bool` checks the same state and uses `@phpstan-assert-if-true !null $this->value` to narrow `T|null` to `T` in the true branch.

- **`raw`**: the field's XML-parsed text or attribute string **before semantic interpretation**. It is not guaranteed to reproduce the original XML bytes, entity spellings or lexical formatting after XML parser normalisation.
- **`value`**: a typed, defensible interpretation. Never silently use today's date, the machine's timezone, a synthetic GUID, or another made-up default.
- **`validity`**: the interpretation state, not a proxy for "the whole feed parsed".
- **`issues`**: zero or more stable, structured explanations. A valid value may still carry warnings.

### Validity states

```php
enum Validity
{
    case Valid;
    case Invalid;
    case Ambiguous;
    case Unsupported;
    case Absent;
}
```

| State | Meaning | Expected `value` |
| --- | --- | --- |
| `Valid` | Exactly one supported interpretation is defensible | Typed value, including a legitimate empty value if applicable |
| `Invalid` | Present but violates the applicable value rules | `null` |
| `Ambiguous` | Present but several plausible interpretations remain | `null` |
| `Unsupported` | Present but the library cannot interpret this representation | `null` |
| `Absent` | Not supplied | `null` |

`Absent` is an ergonomic *presence state*, not moral judgement or necessarily an issue. Missing optional elements should not be reported as errors merely for being absent.

**Important edge case for planning:** A scalar field may occur more than once in an otherwise parseable source. `ObservedValue::$raw` alone cannot represent several raw occurrences faithfully. Do not silently select the first or last occurrence and discard the rest. Two or more occurrences, including identical ones, produce `Ambiguous` with null `raw` and `value`, and a `field.repeated` issue at each occurrence. Retrieve all source occurrences in order with `$owner->source->elements($name, $namespaceUri)`.

### Date interpretation rules

- Impossible calendar dates are invalid, retained raw, never rolled into other dates.
- A timezone must never be supplied silently. If the source is insufficient to produce a unique instant, do not invent one.
- A contradictory weekday and calendar date should be diagnosable; if a unique instant remains defensible, a `Valid` interpretation **with a warning** may be appropriate. Define and test this policy precisely.
- Distinguish malformed syntax, impossible calendar values, unsupported format and genuine ambiguity.
- Preserve enough source information that applications can apply their own fallback or correction policies.
- Accept English RSS date syntax with optional weekday and seconds, a two- or four-digit year, and an explicit zone. Support numeric offsets, UT, GMT, UTC, the RFC 822 US tokens and military offsets except J. Warn for non-Z military offsets and for the unknown local offset denoted by -0000. Missing seconds mean zero. Map years 00–49 to 2000–2049 and 50–99 to 1950–1999 with a warning.
- Validate calendar and clock values before interpreting the zone. Missing zones are ambiguous. ISO 8601, RFC-style comments, IANA zone names, and unfamiliar alphabetic zones are unsupported. Other unrecognized syntax is invalid. A weekday disagreement keeps the calendar instant with a warning.

Example (illustrative):

```xml
<pubDate>Tue, 32 Nov 2026 10:00:00 GMT</pubDate>
```

```php
$date->raw;      // "Tue, 32 Nov 2026 10:00:00 GMT"
$date->value;    // null
$date->validity; // Validity::Invalid
$date->issues;   // contains stable code, e.g. "date.invalid-calendar-date"
```

## 5. Diagnostics and failures

An `Issue` has at least:

- **`code`**: stable machine-readable identifier (e.g. `date.invalid-calendar-date`).
- **`severity`**: informational, warning or error.
- **`message`**: useful human-facing description (never required for branching logic).
- **`location`**: reproducible source location (element/attribute, including sibling position when relevant).
- Use positional paths such as `/*[1]/*[1]/*[3]/@*[2]` for parsed source, and line and column when the XML parser supplies them for syntax errors. Missing values point at the containing element.

Diagnostics must not leak secrets or attempt to include entire large/unsafe source documents by default.

**Scope contract:** `$feed->issues` reports feed/document-level issues. `$item->issues` and `$item->field->issues` report item/field-level issues. Do not promise that `$feed->issues` magically aggregates every unvisited lazy item. If a future full-document diagnostic sweep is needed, design it explicitly as a separate operation.

**Failure boundaries:**
- Malformed XML that cannot form a usable document: a specific parsing exception with accessible diagnostics.
- Well-formed XML with malformed or absent individual data: return the feed and observed values, with issues as appropriate.
- Well-formed XML that is not a supported feed format: a clear unsupported-format failure, not an invented empty feed.
- A feed containing an individual malformed item must not unnecessarily lose unrelated usable entries.
- Require an unnamespaced `rss` root with unqualified `version="2.0"` and exactly one direct unnamespaced channel. Reject other formats or versions, and zero or multiple channels. Report each duplicate channel location. Model only direct unnamespaced items and report misplaced RSS structural elements directly inside recognized containers. Preserve unknown subtrees without promoting their contents.

## 6. Reader fidelity and RSS 2.0 initial field scope

Initial **feed** observations should at least cover common RSS channel semantics: `title`, `description`, `link`, and useful standard fields where present.

Initial **item** observations should at least cover: `title`, `description`, `link`, `guid`, `publishedAt` (from `pubDate`), and enclosures.

**Enclosures** are a repeatable collection. Each enclosure exposes observed `url`, `length` (declared size in bytes) and `type` (declared media type). If the feed declares several, retain all of them in source order. Never treat these claims as verified measurements of the referenced file.

`SourceElement` exposes readonly `?string $namespaceUri, $prefix`, `string $localName`, and `SourceLocation $location`. It has `elements(string $localName, ?string $namespaceUri = null): array` for matching direct children, `attribute(string $localName, ?string $namespaceUri = null): ?SourceAttribute`, `attributes(): array` returning `list<SourceAttribute>`, `children(): array` returning `list<SourceElement|SourcePart>`, and `text(): string` for descendant character data. Null namespace means no namespace. `SourceAttribute` exposes names, `string $value` and location. `SourcePart` exposes `SourcePartKind $kind`, `string $value` and `?string $target`. Its kinds are `Text`, `Cdata`, `Comment` and `ProcessingInstruction`. Extensions, namespace declarations, repeated elements, and mixed content within the root are available through these views. Original bytes, lexical attribute ordering and prolog or epilog content are outside the fidelity guarantee.

Channel title, description, and link are required. An item lacking both title and description receives an issue and stays in the feed. Empty description and full content are valid. Titles, GUIDs, category names, and language values require non-whitespace text. Scalar child markup is unsupported and remains available through source access. `Item::$content` observes only the RSS Content Module's `encoded` element and remains separate from description. GUIDs are opaque with no synthetic fallback. Observe explicit `isPermaLink` independently. An omitted attribute stays absent, and the RSS default of true still applies to the permalink syntax warning. When multiple GUID elements are present, explicit permalink flags are ambiguous and produce `guid.multiple-owners` at each flag location. If none have a flag, that observation stays absent.

Trim only outer XML whitespace for interpreting links and enclosure URLs. Validate absolute ASCII URI syntax under RFC 3986, including percent escapes, with any syntactically valid scheme. Keep the publisher's parsed string in `raw`, and the trimmed string in `value` on success. Relative or malformed references are invalid and non-ASCII IRIs are unsupported. Do not resolve `xml:base`, consult a scheme registry, check reachability, or apply transport policy. Enclosure attributes are required and independent. Accept non-negative decimal lengths including zero and report values outside the platform integer range as unsupported. Accept a single MIME type/subtype token pair without wildcards. Parameterized types are unsupported.

## 7. Architecture, safety and runtime

- Separate XML loading, RSS structure mapping, and field interpretation. XMLReader first checks DTD and size limits. Native DOM then parses the same input bytes and is the only retained tree. Read-only source views never expose DOM nodes. PHP never constructs a second document tree.
- Target PHP 8.3 or later with DOM, XMLReader and a security-patched libxml at or above 2.9.14. Use Composer PSR-4 without third-party runtime packages. If the minimum test lane cannot satisfy the security gate, raise the floor and amend this contract.
- Limit input to 16 MiB before opening XMLReader. During preflight allow at most 32 MiB of decoded names and values, 100,000 source nodes including attributes, and 64 element levels. Reject all DOCTYPE declarations and general entity reference events. Check the DOM for a doctype defensively. Never return a partial result for malformed XML, including trailing errors.
- Guard both XML passes synchronously with a temporary external entity loader that denies all requests. Restore the previous loader and libxml error mode in `finally`. Preserve any pre-existing native error records, which PHP cannot selectively remove. Clear library-added entries if the buffer was originally empty. Sanitize diagnostics and cap XML syntax diagnostics at 16.
- Use `LIBXML_NONET` and add `LIBXML_NO_XXE` when available. Keep entity substitution, DTD loading and validation, XInclude, XML recovery and huge mode off. Parsing uses supplied bytes only and never fetches a resource or runs external helpers. Treat the returned publisher strings as untrusted input.
- Release requires successful isolated file and network canary tests, caller-state restoration, limit checks, and peak-memory measurement on the declared minimum PHP/libxml combination.

## 8. Writer direction — explicitly deferred

A future writer produces standards-compliant RSS/Atom from explicit semantic input. It validates required values and returns precise errors rather than synthesising fields.

Reader observations and writer input models **need not be symmetric**. The writer must not automatically repair a parsed feed or use `ObservedValue` as a mandatory input format.

Format conversion and editorial policy (e.g. omit vs retain an invalid date, or how to mint an Atom identifier for an RSS entry) belong to the calling application.

## 9. Optional inspection — outside v0.1

`ffprobe` might later be useful as a separate optional media-inspection integration, operating on a caller-supplied local file. Its measurements (codec, actual duration, actual size, etc.) must remain separate from the publisher's enclosure declarations.

No network media probing or helper subprocess launch inside the core feed reader. A companion package can be considered if an actual user needs it. Stashd owns acquisition, storage, comparison and publication policy.

## 10. Acceptance examples (minimum)

Plan tests for at least these behaviours, independently observed:

1. `Feed::parse($xml)` reads an ordinary RSS channel and item with the intended `$feed->title->value` property shape.
2. Two iterations of `$feed->items` each return all items in the same order without a consumed-generator error.
3. Impossible calendar date: raw preserved; `value === null`; `Validity::Invalid`; stable issue code and location.
4. Valid date: typed date interpretation with no implicit timezone or rollover.
5. Missing optional value versus present-but-empty value remain distinct.
6. Missing GUID is not replaced with a derived ID.
7. Multiple enclosures survive with independent observed attributes.
8. `description` and namespaced full-content data remain distinct.
9. Unknown namespaced/repeated elements and attributes remain accessible in source order.
10. Duplicated nominally single-valued elements are not silently collapsed.
11. Unreadable XML produces a specific exception and actionable diagnostics.
12. Unknown root/unsupported feed type is not silently treated as an empty RSS document.
13. Invalid field values within one item do not discard neighbouring usable items.
14. External entities, network resources and arbitrary external processes are never invoked by parsing.
15. A `Valid` interpretation may have non-fatal issues where documented (e.g. weekday disagreement).
16. Date ambiguity/unsupportedness are distinguishable from impossible dates.

Tests should be small, explanatory fixtures, with additional real-world feeds added carefully under appropriate permissions. A v0.1 release must not depend on future Stashd integration or a full writer.

## 11. Implementation and review

Commit this contract before implementing the reader. Land the safe XML boundary and source access first, then the RSS mapping and repeatable item collection, then the remaining field interpreters and a PHPStan consumer fixture. Verify each slice through the public API. Keep package publication and merging subject to separate approval.
