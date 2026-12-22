# Design

## Context

- `MappingParser` parses a `selection` into a `SelectionMapping` with `SelectionPart`s (`types`, `limit`, `offset`, `below`, filters), each a property mapping with an optional fallback. `SelectionConverter` computes the parts and builds the selection. Without types it returns null. `SelectionTypeCollector` and the target check read the types.
- `RelatedIdsConverter` (`ids`, `id`) resolves related records through `RelationResolver` or, with `table`, a uid list. It drops records that would not be published and maps translations to their default-language record, so the same id appears for every language.
- A translated page is published with its own uid (`FortletIdGenerator::forRecord`), so its id differs from the default-language page's id.
- `AbstractImageConverter` maps each published reference with `ConversionContext::mapImage()`. The context's record is `$reference->getProperties()`: the reference merged with its file and the file's metadata. `name`, `size` and `extension` are therefore already readable. `CurrentImage` holds the sizes and one crop variant. `ImageSizes::crop()` cuts every size from that variant.
- `sizes()` keeps only integer dimensions, so a `cropVariant` inside a size is dropped silently today.
- `TextConverter` returns the value as a string.

## Goals / Non-Goals

**Goals:**

- Lists of picked pages or items, referenced by id, in the editor's order, in the element's language.
- Document lists with address, name, size and extension of the original files.
- A crop variant per size.
- Plain text from markup.

**Non-Goals:**

- Formatting file sizes or dates. The data stays raw (bytes, ISO dates), and templates format it.
- Shortening texts. The template does it.
- Copying picked pages' data into the element.
- File collections and sorting files by name or date. A download list publishes the references in their order.
- Ordering or filtering picked entries on the server.

## Decisions

### Picked entries as a selection with `ids`

A list of picked pages is sent as `{ pick: pages, ids: [...] }` (optionally `type`, `limit`). The server resolves it at delivery like any selection, so a picked page's new title or image shows without publishing the list's page again. Alternatives:

- **Copy the picked pages' data into the element (`records` on the relation).** Possible today. But the copies go stale: the element would have to be published again whenever a picked page changes. Page changes do not mark the lists that pick them as edited, and tracking that is a new dependency graph.
- **A filter on `id` plus an "as listed" order.** It is more general, but it adds two concepts to the server contract instead of one, and an id filter combined with other filters has no use case here.

`SelectionMapping` gets an optional `ids` part. The parser rejects `order`, `filter` and `below` next to `ids`, and accepts a selection with `ids` and without `types`. `SelectionConverter` computes `ids` as a list, drops non-string entries, and leaves the property out when the list is empty. Without types it sends no `type` and records no types for the check.

### Ids in the element's language

`ids` with `translated: true` looks up each related record in the language of the record being mapped (`sys_language_uid` of the context record), using the overlay of the table: `PageRepository::getPageOverlay` for pages and the record overlay for other tables. A visible translation gives its id. This matches how translated pages are published: with their own uid, under their own id. In the default language the option changes nothing. Without the option, the current behaviour (default-language ids, used for categories) stays.

What happens without a translation follows the site language's configuration, because sites differ:

- **`strict`:** the record is left out, so a page in another language never shows a teaser in the wrong language.
- **`fallback`** (and `free` with fallbacks): the languages in `fallbacks` are tried in their order, and the first visible version gives the id. That is the default-language record when it is the fallback.

The site language is read from the site of the mapped record, as the publisher already does for locales.

A fallback id names a page in another language. The server drops pages of another locale from a page's selections, so such a pick is shown only if the server's rule allows listed pages of a fallback language. That is an open question for the server change.

### `file`, `files` and `fileUrl`

`file` and `files` are registered as further names of the image converters, with identical options and checks. This avoids a document list mapped `as: images`. `fileUrl` is a converter like `imageUrl`, without a size. It takes the public URL of the original file and completes it with `FileAddresses` like the other addresses. It also records the file's use, so changes to the file mark the page as edited, as for images. No sizes are processed for a reference whose data uses only `fileUrl`, because sizes are processed only when a size is asked for.

### Crop variant per size

`sizes()` accepts the key `cropVariant` (a non-empty text) next to the dimensions. `CurrentImage` keeps the image's variant, and `ImageSizes::crop()` takes the size's variant when it has one. The processed file's identity already depends on the crop area, so two sizes with different variants never share a file.

### `stripTags`

`text` with `stripTags: true` runs `strip_tags`, `html_entity_decode` (UTF-8, HTML5) and collapses white space, including non-breaking spaces, then trims. A block end does not add a space. Texts where paragraphs touch would join words, so `</p>`, `<br>` and `</li>` are replaced by a space first.

## Risks / Trade-offs

- **Targets without `ids` support reject elements with picked lists.** Only mappings that use `ids` send it. The README states the server version that is needed.
- **A picked page that is not published on the target is missing from the list.** The same is true of selections. The publication result does not warn about it, because pages are published independently.
- **Translated picks without a translation** disappear in strict languages, and point to the fallback language's page otherwise; the server's locale rule decides whether those are shown (see Open Questions).
- **`stripTags` on texts with intended line breaks** joins them into one line. It is meant for teaser texts and short fields, not for rich text, which keeps `richtext`.

## Open Questions

- The server's form of `ids` is proposed in its own change and is not merged yet. The publisher's implementation waits for it. Under that form:
  - `ids` is a non-empty list of distinct ids, delivered in the listed order;
  - ids the server does not hold are left out;
  - `type` is optional; a stated type, filters and `below` restrict the listed entries, and a stated `order` replaces the listed order;
  - `limit` and `offset` apply;
  - as for all page selections, the page holding the selection and pages in other languages are not picked.

  The publisher sends a subset: `ids` with an optional `type` and `limit`. Filters, ordering and `below` next to `ids` stay invalid in the mapping until a use case needs them.
- File sizes are sent in bytes; the server formats them with a helper, as it does dates.
- Fallback picks: for a site language with fallbacks, the publisher sends the id of the fallback language's page. Under the server's current rule, a page's selections pick only pages of its locale, so that page would be dropped. Either the server lets listed ids of a fallback locale through, or such sites see the same result as `strict` until it does. To be decided with the server change.
