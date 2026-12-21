# Design

## Context

- Data properties are parsed by `MappingParser::property()` into `PropertyMapping`s and converted by `DataMapper` with a `ConversionContext`. The context holds the table, the record, the site and the target.
  - Nested properties are parsed from the option `data` only.
  - A fixed value is written `{ value: ... }`.
  - A bare string means a field name.
- `FlexFormConverter` reads a FlexForm field by path and converts the value with the converter named in `convert`, passing its own `PropertyMapping` on. Options for the inner converter are rejected by `OptionsConverter::validate()`.
- `MapConverter` looks up one value.
- `RelationResolver` resolves relation fields, including MM and category fields, through TYPO3's `RelationHandler`. `RecordVisibility` decides whether a record would be published. `FortletIdGenerator::forRecord()` derives ids from the site's namespace.
- `TypeCheck::problems()` checks a document before it is sent. `TypeCheck::mappingProblems()` checks a mapping against a target for the console command.
- The Fortlet server defines a selection as `{ pick, type, filter, order, limit, offset, below }`. Its `type` is a string, or a list in servers that accept several types. It resolves selections at delivery. It leaves out the page that holds a page selection, and keeps to that page's language. That is what TYPO3 teaser lists do with `excludeUid` and the language constraint, so the publisher sends neither.

## Goals / Non-Goals

**Goals:**
- A typical dynamic teaser list element can be mapped without code of the installation: page types, categories, a starting point and a limit from its FlexForm, a fixed ordering.
- No uids in published data: categories and starting points travel as Fortlet ids.
- A target that cannot resolve the selection's types is noticed before sending, and by the console check.

**Non-Goals:**
- Fallback chains for images (preview image, document preview, image of an ancestor). They are a separate mapping feature and do not block lists.
- Lists picked by hand with their own order. A selection orders by properties, not by a list of ids.
- Several starting points, and starting points without their subtree. The server has a single `below` that includes the subtree.
- Pagination of lists.

## Decisions

### 1. The selection's parts are property mappings

```yaml
entries:
  as: selection
  pick: pages
  types:
    field: pi_flexform
    as: flexform
    path: settings.pageTypes
    convert: { as: map, list: true, values: { 300: news, 302: event } }
    otherwise: [news, event]
  filter:
    - property: categories
      in: { field: pi_flexform, as: flexform, path: settings.categories, convert: { as: ids, table: sys_category } }
  order:
    - { property: sortDate, direction: desc }
  limit: { field: pi_flexform, as: flexform, path: settings.maxItems, convert: integer, otherwise: 6 }
  below: { field: pi_flexform, as: flexform, path: settings.startingpoint, convert: { as: id, table: pages } }
```

- `pick` and `order` are written as they are sent; they describe the list, not the record.
- `types`, `limit`, `offset`, `below` and the comparison values of filters (`equals`, `in`, `from`, `to`) are parsed by `property()`, so every converter and `{ value: ... }` work there.
- `otherwise` is taken off before parsing, and is kept on the selection's own options per part. That way the inner converter's option check does not see it.

`SelectionConverter` implements `ReadsNoField`, converts each part through `ConversionContext::convert()`, applies the fallbacks, drops empty parts, and writes `type` as a string when there is one type.

- Alternative: a single `data` option with the selection's keys, parsed like `object`. Rejected: `pick`, `order` and filter property names would have to be written as `{ value: ... }`, and filters are a list, not an object.
- Alternative: a generic `otherwise` for every property. Deferred: it changes the parsing of all properties; selections need it now, and `map` already has `default`.

### 2. Empty means "not restricted"

TYPO3's teaser processors skip a setting that is empty: no categories means no category constraint, no starting point means the whole site. The converter does the same:
- an empty filter value without fallback drops the filter;
- an empty `limit`, `offset` or `below` is left out;
- empty `types` without fallback leave out the whole property, because the server requires a type.

`below` takes the first id when the value holds several. The README states that several starting points are not supported.

### 3. `id` and `ids`

- `ids` gives the ids of the records of a relation field, through `RelationResolver`. With `table`, the value is read as a comma-separated uid list of that table instead.
- Only records that `RecordVisibility` accepts count. A translated record counts as its default-language record (`l10n_parent`), so a translation and its original give the same id. Ids are derived from the live uid with `FortletIdGenerator` and the site of the context, and duplicates are dropped.
- `id` is `ids` limited to the first record.
- Both read the field, unlike `object`.

For categories this gives stable, opaque values: a page's `categories` and a list's filter carry the same ids. A renamed category keeps its id. The server compares them as strings with `in`, and "any of" matches TYPO3's category constraint.

- Alternative: category titles or slugs. Rejected: they change with editing and with the language.

### 4. `map` with `list`

`list: true` splits the value at commas, trims the parts, looks each up as today (including `default`), and drops parts without an entry. The result is a list; an empty list leaves the property out. A value that already is a list (from a FlexForm with several values) is used as it is.

### 5. `convert` with options

`FlexFormConverter` accepts in `convert` a converter name, as today, or a mapping `{ as: <name>, ...options }`. The parser parses that mapping with `property()` at the location `<property>.convert`, without a field, and stores the resulting `PropertyMapping` in the option. `ConversionContext::convert()` gets an overload that takes a `PropertyMapping`, so the inner converter sees its own options. A name keeps the current behaviour, where the outer mapping is passed on.

### 6. Types of selections in the checks

- **At publish time:** `SelectionConverter` reports the kind (`page` or `item`) and the type names it sends to a collector on the context. It works like `FileUsageCollector` for file usage. `PageDocument` and `ItemDocument` carry these types, and `TypeCheck::problems()` checks them like the types of slots. A selection type the target lacks stops the publication with the usual message.
- **In the console:** `TypeCheck::mappingProblems()` walks the properties of all types. For each selection it collects the fixed types, the `values` of a `map` that produces the types (also inside `convert` of a `flexform`), and `otherwise`. The location is that of the property.

Types computed by other converters cannot be known statically; they are checked only at publish time.

- Alternative: recognise selections in the document data by their shape. Rejected: any data object with `pick` and `type` would be taken for one.

## Risks / Trade-offs

- **[Server without type lists]** A server that accepts only one type rejects a list. → One type is sent as a string. The README names the server version needed for several types, once released.
- **[Entries not published]** A list shows only pages that are on the target. → The list is correct for what is published. Pages are published with their subtrees or by the scheduled run, as today.
- **[Ordering property missing on some pages]** Pages without the ordering property sort as the server defines it. → The site mapping gives every listed page type the property; the README example shows it.
- **[Category ids on translated pages]** Whether a translated page relates to default-language or translated categories depends on the TYPO3 configuration. → `ids` maps translated records to their default-language record, so both cases give the ids the lists filter on.

## Open Questions

- Should the ids of hidden records referenced from a list's FlexForm (a hidden category) be dropped silently, or reported in the publication result? The spec drops them, as TYPO3's query would find nothing for them either.
