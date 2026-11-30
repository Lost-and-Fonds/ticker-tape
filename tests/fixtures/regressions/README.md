# Feed pathology corpus

These are small RSS 2.0 documents with specific input conditions and independently
specified outcomes. Historical reports are evidence that a condition matters;
neither another reader's output nor its repair policy defines the expected result.
“Source” means the XML-parsed tree and decoded character data, not a copy of the
original bytes. For example, a declaration can move in that tree, while changing
the spelling of an entity leaves no observable difference.

All fixtures here, the generated variants, and the inline cases cited below were
authored for Ticker Tape and are redistributable under its [MIT license](../../../LICENSE).
No upstream tests, fixture bytes, or publisher content were imported. URLs in the
inputs are fictitious; running the tests does not fetch them.

Paths below are relative to this directory unless noted. Related conditions share a
document when that makes the distinction observable (for example, the same GUID
on two entries). R05 is written as an explicit byte in the test to keep the
control character visible in code review. F12 extends an existing inline test.
F03, F16, F17, and D01 share the metamorphic seed rather than maintaining copies.

## Source fidelity and interpretation

**Contract** refers to the [v0.1 design contract](../../../docs/CONTRACT-v0.1.md).
Other references: [RSS 2.0], [RSS Profile], [RSS Content Module], [XML 1.0], [XML Namespaces],
[XML Base], [RFC 3986], and [Podcast Namespace]. Extension values and enclosure
attributes are publisher declarations only.

| ID and condition | Fixture | Evidence and failure mechanism | Expected result and rule |
| --- | --- | --- | --- |
| F01 — `source` is a prefix and an RSS name | [source-prefix-collision.xml](fidelity/source-prefix-collision.xml) | [FeedKit #215] reported a `source:markdown`-only item failing because the presence check matched the prefix `source` but the element lookup did not. The [10.5.1 fix] also tests coexistence with a real RSS `source`. | An item with only Markdown has no RSS `source`; when both are present, retrieve each independently by expanded name (XML Namespaces; Contract §6). |
| F02 — no-namespace `encoded` | [encoded-namespace-lookalikes.xml](interpretation/encoded-namespace-lookalikes.xml) | [GoFeed #303]: the item reader selected the branch but did not consume the element, so it confused `</encoded>` with the end of the item and lost the feed. [Fix and fixture: #317]. | Retain the item and the unqualified element, with absent typed content (Contract §§5–6). |
| F03 — Content Module under another prefix | [metamorphic-baseline.xml](interpretation/metamorphic-baseline.xml), prefix variant | Complement of F02; also motivated by hard-coded podcast prefix dispatch in [Partytime #11]. | Recognize `{http://purl.org/rss/1.0/modules/content/}encoded` regardless of prefix, including a local default namespace (RSS Profile §5.2.1; XML Namespaces; Contract §6). |
| F04 — `content` prefix on an unrelated URI | [encoded-namespace-lookalikes.xml](interpretation/encoded-namespace-lookalikes.xml) | Independent inverse of F03, motivated by the prefix-specific dispatch in [GoFeed #317][Fix and fixture: #317]. | Keep the unrecognized expanded name as source; no standard content value (Contract §6). |
| F05 — children in RSS `cloud` | [cloud-with-nested-item.xml](fidelity/cloud-with-nested-item.xml) | [GoFeed #304]: encountering a start tag where an immediate `</cloud>` was expected discarded the feed. [#318] skips the subtree. | An RSS `item` is not defined inside `cloud` (RSS Profile §4.1.1.5), but this document is well-formed XML. Retain the subtree, don't promote its nested item, and read the items on either side (Contract §§5–6). |
| F06 — numeric-looking text | [podcast-declarations.xml](fidelity/podcast-declarations.xml) | [Partytime catalogue], `numeric-only-text`: [scalar coercion] turned text into numbers, which text consumers then discarded. The report names title, description and copyright; numeric GUID is an independent extension of the same condition. | `007`, `0`, and `0012` remain strings, including leading zeroes; an opaque GUID is not a number (Contract §§4, 6). |
| F07 — zero-valued soundbite attribute | [podcast-declarations.xml](fidelity/podcast-declarations.xml) | [Partytime catalogue], `soundbite-starts-at-zero`: [soundbite handler] dropped the item extension via a numeric truthiness check. | Preserve `startTime="0"` as the source string `"0"` and keep its duration and text. No typed podcast observation is defined (Podcast Namespace `soundbite`; Contract §6). |
| F08 — identical repeated enclosures | [podcast-declarations.xml](fidelity/podcast-declarations.xml) | [RSS Parser #254]: [implementation] returns the first enclosure only; open proposals [#168] and [#282] add lists. The report covers multiple enclosures; identical repetition is our additional stressor. | Return all enclosure observations, including the identical pair, with distinct source positions. RSS interoperability advice about limiting publishers to one enclosure does not require a reader to discard declarations (RSS Profile §4.1.1.20.5; Contract §6). |
| F09 — identical GUIDs in separate items | [podcast-declarations.xml](fidelity/podcast-declarations.xml) | Contract-derived. An application may mistake a publisher identifier for a uniqueness constraint while ingesting a feed. | Read both items in order and report the same opaque GUID on each. Deduplication belongs to the application (Contract §§1, 5–6). |
| F10 — links in CDATA | [description-boundaries.xml](fidelity/description-boundaries.xml), [relative-link-with-base.xml](interpretation/relative-link-with-base.xml) | [Feedparser #148]: the original report was about an **absolute** RSS link gaining a query parameter, with no confirmed cause or linked fix. A later comment used a relative image URL in description markup. [Resolution docs] and an [XML Base test] show relative rewriting is a separate, intentional behavior. | Keep a relative `href` in description data, and preserve an absolute CDATA item link with its query unchanged. CDATA does not change the kind of URI supplied (XML 1.0 §2.7; Contract §§1, 6). |
| F11 — escaped CDATA delimiters | [description-boundaries.xml](fidelity/description-boundaries.xml) | The [Partytime catalogue] proposes stripping nested markers from a **malformed** GUID example. This is a distinct, well-formed case: an escaped marker in a description is data after one XML decode. | The resulting `<![CDATA[…]]>` string is retained as text, with no secondary unwrapping (XML 1.0 §§2.7, 4.6; Contract §§4, 6). |
| F12 — scalar with XML child markup | [`FieldTest::testPreservesPublisherIdentityAndKeepsContentAndDescriptionSeparate`](../../FieldTest.php) | Contract-derived. Flattening a scalar to text can hide real child elements. | The description is `Unsupported`, with decoded descendant text in `raw`, null `value`, and `field.element-content` at its source path; the child element remains accessible (Contract §§4–6). |
| F13 — entity-like literals inside CDATA | [description-boundaries.xml](fidelity/description-boundaries.xml) | XML 1.0 §2.7; the [Partytime tag-value decoder][scalar coercion] is additional motivation to keep the XML and content decoding boundaries distinct. | Preserve `&amp;`, `&#x41;`, and `&nbsp;` literally inside the CDATA, including in the typed description (Contract §§4, 6). |
| F14 — relative item URI with inherited `xml:base` | [relative-link-with-base.xml](interpretation/relative-link-with-base.xml) | [Feedparser documents and tests][Resolution docs] resolution. This case exercises the opposite consumer contract without attributing a relative-URI bug to #148. | The base attribute and relative URI stay accessible. Ticker Tape requires an absolute URI, so the relative link has `uri.invalid-syntax` and null `value`, even inside CDATA (XML Base; RFC 3986; Contract §6). |
| F15 — RSS `author` and `dc:creator` | [author-and-creator.xml](fidelity/author-and-creator.xml) | [GoFeed #364] reported failed person splitting and lost free text containing parentheses or `@`, in separate entries. [#365] adds author, creator, and other translation tests. This fixture also checks coexistence. | Preserve both XML-decoded source fields independently, including angle brackets, parentheses, and handles. No precedence or person model (RSS 2.0 `author`; Contract §6). |
| F16 — UTF-8 BOM and non-ASCII text | [metamorphic-baseline.xml](interpretation/metamorphic-baseline.xml), UTF-8 BOM variant | XML 1.0 §4.3.3. A byte signature can be mistaken for text, or the reader may assume ASCII. | BOM does not appear in any text; both accented text and the euro sign decode unchanged (Contract §§4, 6–7). |
| F17 — ISO-8859-15 euro | [metamorphic-baseline.xml](interpretation/metamorphic-baseline.xml), ISO-8859-15 variant | XML 1.0 §4.3.3; ISO-8859-15 maps byte `A4` to `€`, unlike ISO-8859-1. The existing limit test uses that expansion but does not assert successful text decoding. | Respect the declared encoding and expose the same decoded UTF-8 strings as F16 (Contract §§4, 6–7). |
| D01 — source date independent of runtime timezone | [metamorphic-baseline.xml](interpretation/metamorphic-baseline.xml), timezone variant | [SimplePie #439] is an API question about retrieving raw dates; the issue reports `get_date(null)` working at the time, unlike `get_gmdate(null)`. [Historical accessor code] distinguishes raw and formatted dates. [#440] addresses unrelated PHPDoc, not date parsing. | Preserve both source dates, including outer spaces on the unzoned date. Honor the explicit offset; keep the missing-zone date ambiguous without a default (RSS 2.0 `pubDate`; Contract §4). |

Additional conditions in [podcast-declarations.xml](fidelity/podcast-declarations.xml):

| ID and condition | Evidence and failure mechanism | Expected result and rule |
| --- | --- | --- |
| P01 — unknown duration | [Partytime catalogue], `invalid-duration`: the [duration helper] assumes 30 minutes for unparseable input; the [upstream duration tests] assert that fallback. | Keep the exact duration text; make no claim about elapsed time (Contract §§1, 6). |
| P02 — no show type or episode type | [Partytime catalogue], `missing-itunes-type`, is about **show type**. Apple documents an [episodic show default]; it is not an episode type. Missing item `itunes:episodeType` is a separate, contract-derived variant. | Preserve both absences (no `itunes:type` on the channel and no `itunes:episodeType` on the item). Consumer presentation defaults are not publisher metadata (Contract §§1, 4, 6). |
| P03 — transcript relations | [Partytime catalogue], `transcript-rel-is-not-captions`: [transcript handler] writes `captions` for every truthy relation. | Keep `alternate`, `captions`, and an absent relation distinct. This says nothing about the validity of `alternate` under the Podcast Namespace's `transcript` definition (Contract §6). |
| P04 — entry without an enclosure | [Partytime catalogue], `item-without-enclosure`; [item parser] rejects it as non-playable. | Keep the written entry with an empty enclosure list. An RSS item is not required to be a playable episode (RSS 2.0 `item`; Contract §§5–6). |
| P05 — multiple enclosure media types | [Partytime catalogue], `prefer-audio-enclosure`; [item parser] selects one. See also F08. | Retain image and audio declarations in source order. No ranking, media verification, or choice of the “real” enclosure (Contract §§1, 6). |
| P06 — repeated and unknown podcast elements | [Podcast Namespace] allows multiple transcripts; the catalogue and [Partytime #49] illustrate that selective typed mapping can omit elements. Repeated synthetic `fieldNote` is an independent unknown-name example. | Retrieve all same-name siblings in order by namespace URI, including elements with no typed support (Contract §6). |

## Document rejection

All seven conditions invalidate the XML document. `Feed::parse` must throw
`ParseException` without returning any items. The first diagnostic is an
`xml.malformed` error with the line containing the defect and a positive
parser-supplied column in the two supported lanes. Tests do not depend on the
error wording, the number of follow-on errors, or the exact column
(Contract §§5, 7).

| ID and condition | Fixture | Evidence, failure mechanism, and rule |
| --- | --- | --- |
| R01 — repeated namespace declaration | [duplicate-namespace.xml](rejection/duplicate-namespace.xml) | [Partytime catalogue] proposes coalescing identical declarations. XML forbids the repeated attribute even when both values agree (XML 1.0 §3.1; XML Namespaces §6.3). |
| R02 — repeated GUID attribute | [duplicate-guid-attribute.xml](rejection/duplicate-guid-attribute.xml) | Same catalogue proposal, applied to `isPermaLink`; this is a document syntax error, unlike repeated sibling GUID elements (XML 1.0 §3.1). |
| R03 — bare ampersand | [bare-ampersand.xml](rejection/bare-ampersand.xml) | Catalogue proposes escaping stray ampersands; a bare `&` in XML character data outside CDATA is not a complete reference (XML 1.0 §§2.4, 4.1). |
| R04 — whitespace before the declaration | [late-xml-declaration.xml](rejection/late-xml-declaration.xml) | XML 1.0 §2.8 mandates declaration placement. [Partytime's XML wrapper][scalar coercion] trims the input; trimming would conceal this defect. |
| R05 — disallowed control character | `RegressionTest::malformedDocuments`, with literal byte `01` inside title text | Contract-derived; U+0001 is excluded from the XML 1.0 `Char` production (§2.2). |
| R06 — undefined HTML entity | [undefined-html-entity.xml](rejection/undefined-html-entity.xml) | Contract-derived; `nbsp` is an HTML name, not one of XML's predefined entities (XML 1.0 §§4.1, 4.6). Compare the valid literal inside CDATA in F13. |
| R07 — trailing second document | [trailing-html.xml](rejection/trailing-html.xml), [concatenated-documents.xml](rejection/concatenated-documents.xml) | [Partytime catalogue] proposes reading only the first complete feed. An HTML page or another RSS root after RSS is a second element, not epilog `Misc` (XML 1.0 §2.8). |

## Metamorphic relationships

`MetamorphicTest` takes a single [baseline](interpretation/metamorphic-baseline.xml)
and changes one input dimension at a time. Tests use explicit expected
observations, including on the baseline, so a result that is consistently wrong
cannot pass just by agreeing with its transformed version.

| Transformation | Invariant and why | Observable source difference |
| --- | --- | --- |
| Rename `content` to `body` | Same content, separate description, and ordered items. The URI and local name still identify the Content Module. | Prefix and root namespace declaration name change. |
| Move declaration from `rss` to `channel` | Same content and prefix; both declaration sites are ancestors of the only use. | Declaration now belongs to `channel` and isn't an attribute of `rss`. An inherited binding isn't reported as a local declaration. |
| Use the Content Module as the default namespace on `encoded` only | Same expanded element name and same content. The unprefixed `format` attribute is still unqualified, and the default does not extend to RSS siblings. | `encoded` has no prefix and owns a local default declaration. |
| Replace predefined entities with decimal or hex references | The spellings expand to the same characters and do not create child markup. | No change in decoded text or `Text` kind; the spelling is outside the contract. |
| Replace escaped markup with equivalent CDATA | Same character data supplies the same typed full content. | `Text` becomes `Cdata`; the part's decoded value does not change. |
| Use UTF-8 with BOM or ISO-8859-15 instead of UTF-8 without BOM | Same Unicode characters, fields and item order. The signature or declaration describes the encoding. | No promised tree change; the test checks text, part kind and a stable element path. Encoding bytes and XML declaration are outside the source view. |
| Insert a foreign `encoded` subtree before standard `encoded` | Same typed fields and item order; a foreign expanded name and its descendants cannot supply recognized direct children. | The foreign subtree is readable and the following content element's positional path shifts. |
| Switch default timezone from UTC to Pacific/Auckland | The zoned date has the same explicit offset, and the unzoned date remains ambiguous, because neither depends on PHP's default. | No source change; identical date text and diagnostic path. The previous timezone is restored after the test. |
| Complete a traversal while another is paused, then resume it | Both cursors return the same entries in order with independent positions, fresh item models, and locally scoped issues. | No source change; item paths and issue locations are stable across traversals despite different model identities. |

## Boundaries and remaining coverage

- The existing suites still cover unsupported RSS 1.0/RDF, missing GUIDs,
  duplicate scalars, mixed content, absent fields, malformed XML and a second
  bare root. The corpus adds actual trailing-feed cases, malformed token classes,
  repeated enclosures and cross-item GUID repetition. Its namespace tests exercise
  scope and defaulting in addition to existing single-document prefix coverage.
  Its traversal test adds fresh identity and diagnostic isolation to the existing
  ordering and cursor tests.
- The catalogue's owner-less `locked`, item `contentLink`, and podcast-specific
  alias cases do not get separate fixtures: they use the generic element,
  attribute-absence and namespace behavior demonstrated here and in `XmlTest`.
  Spelled-out durations are another instance of uninterpreted duration text;
  parsing units, Apple defaults, captions normalization, author fallback, date
  repair and picking a preferred enclosure would require separate policy decisions.
- The gist's doubled opener, serialized garbage attributes, literal nested CDATA,
  unclosed link, and HTML-wrapped RSS are additional malformed-envelope or syntax
  variants. They do not justify new recovery behavior or a fixture for every way
  XML can be invalid. The fork-specific high-entity-count case is outside this
  corpus: it concerns limit policy and would need a separate boundary test against
  Ticker Tape's own budget. Existing security and memory checks remain the gates.
- These are synthetic cases, not a compatibility survey. Namespace rebinding
  combined with modeled fields, more encoding families, and systematic tests at
  libxml and Ticker Tape resource limits remain candidates. No production-feed
  snapshots or upstream differential runner are part of this suite.

[RSS 2.0]: https://www.rssboard.org/rss-specification
[RSS Profile]: https://www.rssboard.org/rss-profile
[RSS Content Module]: https://web.resource.org/rss/1.0/modules/content/
[XML 1.0]: https://www.w3.org/TR/xml/
[XML Namespaces]: https://www.w3.org/TR/xml-names/
[XML Base]: https://www.w3.org/TR/xmlbase/
[RFC 3986]: https://www.rfc-editor.org/rfc/rfc3986
[Podcast Namespace]: https://github.com/Podcastindex-org/podcast-namespace/blob/main/docs/1.0.md
[FeedKit #215]: https://github.com/nmdias/FeedKit/issues/215
[10.5.1 fix]: https://github.com/nmdias/FeedKit/commit/5ba9588d78f4ec19e76f95a2a2966668788c9c70
[GoFeed #303]: https://github.com/mmcdole/gofeed/issues/303
[Fix and fixture: #317]: https://github.com/mmcdole/gofeed/pull/317/files
[GoFeed #304]: https://github.com/mmcdole/gofeed/issues/304
[#318]: https://github.com/mmcdole/gofeed/pull/318/files
[GoFeed #364]: https://github.com/mmcdole/gofeed/issues/364
[#365]: https://github.com/mmcdole/gofeed/pull/365/files
[RSS Parser #254]: https://github.com/rbren/rss-parser/issues/254
[implementation]: https://github.com/rbren/rss-parser/blob/2ea1d8f901bc804b064798d1a45ca82d984ebbee/lib/parser.js#L214
[#168]: https://github.com/rbren/rss-parser/pull/168
[#282]: https://github.com/rbren/rss-parser/pull/282
[Feedparser #148]: https://github.com/kurtmckee/feedparser/issues/148
[Resolution docs]: https://github.com/kurtmckee/feedparser/blob/main/docs/resolving-relative-links.rst
[XML Base test]: https://github.com/kurtmckee/feedparser/blob/main/tests/wellformed/base/entry_content_xml_base.xml
[SimplePie #439]: https://github.com/simplepie/simplepie/issues/439
[Historical accessor code]: https://github.com/simplepie/simplepie/blob/1.3.1/library/SimplePie/Item.php
[#440]: https://github.com/simplepie/simplepie/pull/440
[Partytime catalogue]: https://gist.github.com/nathangathright/23584bc9d32c31db58ec482e7cbf80f0/38c8584f501432282a8c4c37abc4170f87d3946f
[Partytime #11]: https://github.com/RyanHirsch/partytime/issues/11
[Partytime #49]: https://github.com/RyanHirsch/partytime/issues/49
[scalar coercion]: https://github.com/RyanHirsch/partytime/blob/00ed7c9ffbfe3bbe627e690991ea7ff69fe89688/src/parser/xml-parser.ts
[soundbite handler]: https://github.com/RyanHirsch/partytime/blob/00ed7c9ffbfe3bbe627e690991ea7ff69fe89688/src/parser/phase/phase-1.ts#L218
[transcript handler]: https://github.com/RyanHirsch/partytime/blob/00ed7c9ffbfe3bbe627e690991ea7ff69fe89688/src/parser/phase/phase-1.ts#L92
[duration helper]: https://github.com/RyanHirsch/partytime/blob/00ed7c9ffbfe3bbe627e690991ea7ff69fe89688/src/parser/shared.ts#L108
[upstream duration tests]: https://github.com/RyanHirsch/partytime/blob/00ed7c9ffbfe3bbe627e690991ea7ff69fe89688/src/parser/__test__/item.test.ts#L646
[item parser]: https://github.com/RyanHirsch/partytime/blob/00ed7c9ffbfe3bbe627e690991ea7ff69fe89688/src/parser/item.ts
[episodic show default]: https://podcasters.apple.com/support/3143-how-to-set-the-order-of-podcast-episodes
