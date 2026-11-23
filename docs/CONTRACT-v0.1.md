# Ticker Tape — v0.1 Design Contract

**Status:** design baseline for planning, not an implemented or released API  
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
use TickerTape\Validity;

$feed = Feed::parse($xml); // Caller supplies XML bytes/text.

echo $feed->title->value;
echo $feed->title->raw;

foreach ($feed->items as $item) {
    echo $item->title->value;

    if ($item->publishedAt->validity === Validity::Valid) {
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

The above is **the public experience to plan around**, not a mandate for one internal parser architecture. Do not turn the entry point into a manager/factory/service-container API.

### Top-level objects

- `Feed`: `Feed::parse(string $xml): Feed`, feed-level observed properties, `items`, `issues`, and extension access.
- `Item`: observed entry properties, repeatable collections such as `enclosures`, `issues`, and extension access.
- `ObservedValue<T>`: typed interpretation and source observation.
- `Issue`: structured, machine-actionable diagnostic.
- `Enclosure`: fields independently observed, not verified measurements of a network resource.
- `Validity`: enum of interpretation states.

Use PHPDoc generics where native PHP does not support generic property declarations. Keep IDE/type safety strong and avoid exposing `mixed` everywhere merely because it is easiest.

### `$feed->items` must be repeatable

`$feed->items` is a property holding an iterable collection (e.g. `IteratorAggregate`) whose `getIterator()` can yield `Item` objects. **Do not expose a one-shot PHP `Generator` instance** as the property.

Iterating twice must work. Lazy materialisation of `Item` objects is desirable. That does **not** promise streaming XML parsing, bounded memory, or constant-memory access: a DOM-backed implementation could still load the document up front. Any true streaming guarantee needs independent evidence and tests.

Do not require helper methods such as `first()`, `all()`, pagination or random access in v0.1.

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

This is a conceptual signature; implementation may improve generic typing or factory construction **without changing the four observable properties**.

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

**Important edge case for planning:** A scalar field may occur more than once in an otherwise parseable source. `ObservedValue::$raw` alone cannot represent several raw occurrences faithfully. Do not silently select the first or last occurrence and discard the rest. Plan an explicit way to access all source occurrences, and flag any resulting ambiguity in the typed convenience field. The exact repeated-scalar access API is a deliberate design decision to resolve before coding, not permission to drop duplicates.

### Date interpretation rules

- Impossible calendar dates are invalid, retained raw, never rolled into other dates.
- A timezone must never be supplied silently. If the source is insufficient to produce a unique instant, do not invent one.
- A contradictory weekday and calendar date should be diagnosable; if a unique instant remains defensible, a `Valid` interpretation **with a warning** may be appropriate. Define and test this policy precisely.
- Distinguish malformed syntax, impossible calendar values, unsupported format and genuine ambiguity.
- Preserve enough source information that applications can apply their own fallback or correction policies.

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
- Optional structured context where it adds diagnostic value.

Diagnostics must not leak secrets or attempt to include entire large/unsafe source documents by default.

**Scope contract:** `$feed->issues` reports feed/document-level issues. `$item->issues` and `$item->field->issues` report item/field-level issues. Do not promise that `$feed->issues` magically aggregates every unvisited lazy item. If a future full-document diagnostic sweep is needed, design it explicitly as a separate operation.

**Failure boundaries:**
- Malformed XML that cannot form a usable document: a specific parsing exception with accessible diagnostics.
- Well-formed XML with malformed or absent individual data: return the feed and observed values, with issues as appropriate.
- Well-formed XML that is not a supported feed format: a clear unsupported-format failure, not an invented empty feed.
- A feed containing an individual malformed item must not unnecessarily lose unrelated usable entries.
- Define behaviour for duplicate structural elements, illegal nesting and unsupported top-level formats as part of the plan.

## 6. Reader fidelity and RSS 2.0 initial field scope

Initial **feed** observations should at least cover common RSS channel semantics: `title`, `description`, `link`, and useful standard fields where present.

Initial **item** observations should at least cover: `title`, `description`, `link`, `guid`, `publishedAt` (from `pubDate`), and enclosures.

**Enclosures** are a repeatable collection. Each enclosure exposes observed `url`, `length` (declared size in bytes) and `type` (declared media type). If the feed declares several, retain all of them in source order. Never treat these claims as verified measurements of the referenced file.

Extensions must be accessible, including unknown namespaced elements and attributes, without pretending Ticker Tape knows their semantics. Preserve namespace URIs/local names, relevant values/attributes, occurrence multiplicity and sibling ordering. The precise extension API is for the implementation plan, but the fidelity requirement is non-negotiable.

Keep distinct source concepts distinct. In particular, standard `description` and richer full-content extensions should not silently collapse into a single field. A missing GUID remains missing. Never generate identity or deduplicate entries.

Do not promise lossless reserialization of arbitrary XML from typed fields. The raw document's byte-for-byte preservation remains the calling application's job.

## 7. Safety and runtime boundaries

- Parse supplied data only; **no implicit HTTP requests**.
- Do not resolve external XML entities, perform network DTD retrieval or allow XXE. Plan defensible handling of DTDs, entity expansion, large documents and parser resource limits.
- Never execute code or helpers as a side effect of `Feed::parse()`.
- Do not fetch or probe enclosure URLs.
- No database, framework, storage, or Stashd runtime dependency.
- PHP version floor, dependency policy, exception hierarchy and namespace details should be evaluated in the plan, not guessed from unrelated Stashd requirements.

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

## 11. Planning decisions Sol must resolve

Before implementation, propose and justify decisions for:

1. The exact public PHP types and property signatures, including generic typing and practical ergonomics.
2. **Repeated scalar fields** (source occurrence access without loss; scalar convenience field ambiguity).
3. Source extension access without exposing mutable DOM internals or silently discarding structure.
4. Lazy/repeatable iteration, parser lifetime, diagnostic lifetime, and memory implications.
5. Date parser semantics for timezone omission, weekday mismatch, invalid/unsupported strings.
6. Minimal supported PHP version, dependencies, exception taxonomy and resource limits.
7. Which RSS 2.0 fields/extensions belong in v0.1 versus later.
8. Test corpus strategy and the minimum genuinely independent acceptance tests.
9. Package layout and rollout milestones, each with verifiable exit criteria.

If proposed choices conflict with this contract, surface the conflict for review rather than implementing a convenient reinterpretation.

## 12. Definition of done for the **planning phase**

Produce an implementation plan and public API proposal, not working parser code. The proposal should contain:

- concise architectural sketch and package/file layout;
- usage examples and exact public API signatures;
- explicit decisions on all open questions above;
- acceptance test matrix and security/edge-case strategy;
- small, ordered implementation slices with pass/fail exit criteria;
- risks, intentional deferrals, and questions requiring product decisions.

**Do not start implementation, add dependencies, publish a package, or modify the spec without explicit approval.** The plan should be reviewable independently before any coding starts.
