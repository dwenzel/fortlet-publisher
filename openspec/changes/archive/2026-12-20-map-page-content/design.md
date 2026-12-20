# Design

## Context

`StructurePageMapper` produces the page document from the page record alone (id, name, slug, root flag, parent, metadata, locale). `PageActionController` maps the page, `Publisher` sends it through `TargetClient` and records the outcome, and `PageStateResolver` derives the state per target from the publication records and the page's `tstamp`. The Fortlet server on its main branch accepts a page with `type`, `data` and `slots`; each slot holds embedded items (`id`, `name`, `type`, `data`, `slots`) or references to independent items; data is validated against the type's JSON Schema, and `GET /api/v1/types` lists the page and item types with their slots. Content in an installation lives in columns of a page, in content elements nested in other elements through a parent field (as grid or container extensions do), in inline child records, and in elements that include other elements.

## Goals / Non-Goals

**Goals:**
- A file format, owned by this extension, that an installation fills with its own type names, columns and fields.
- Page type, page data and slots with embedded items, built from that file.
- Converters for the common kinds of fields, and a way for an installation to add its own.
- A check of a mapping against a target, in the publish action and on the console.
- "Edited" in tree and buttons covers content changes.

**Non-Goals:**
- Independent records as standalone items, references from slots to them, and selections (next change).
- Images and files (waits for managed assets on the server).
- Translations: the extension publishes the default language only, as today.
- Validating data against the target's JSON Schemas in the extension: the target does it and its violations are already shown.
- A backend editor for the mapping file.

## Decisions

### Where the mapping lives
The site configuration gets the key `fortletMapping` with an `EXT:` path or a path relative to the project root, next to `fortletTargets`. The file is YAML. It is loaded once per request and validated as a whole; a problem makes every page of the site not publishable, with the file and the location of the problem as reason.
*Alternative:* the mapping inside the site configuration. Rejected: it is long, and keeping it in its own file lets a project keep it where its templates are.

### File format
```yaml
pages:
  default:                       # used for page types without own entry
    type: page
    slots:
      main: { column: 0 }
  types:
    '120':                       # page type (doktype)
      type: event
      data:
        start: { field: tx_event_start, as: date }
      slots:
        main: { column: 0 }
content:
  types:
    text:                        # content type (CType)
      type: text
      data:
        headline: { field: header }
        body: { field: bodytext, as: richtext }
    two_columns:
      type: columns
      slots:
        left:  { parentField: tx_container_parent, column: 201 }
        right: { parentField: tx_container_parent, column: 202 }
    accordion:
      type: accordion
      slots:
        panels: { relation: tx_accordion_panels, type: panel, data: { title: { field: title } } }
    shortcut:
      include: records           # replaced by the elements it refers to
```
A property is `{ field, as, ... }` with `as` defaulting to `text`, or `{ value }` for a fixed value. Keys of `pages.types` and `content.types` are TYPO3 values; they occur only in the file, never in the published data.

### Converters
`Converter` interface: `convert(ConversionContext $context, array $options): mixed`, where the context holds the record, its table and the site. Converters are services tagged `fortlet.converter` with a name; built-in names: `text`, `integer`, `number`, `boolean`, `date` (ISO 8601), `lines`, `richtext`, `link`, `flexform` (option `path`, plus `as` for the value), `records` (relation field; maps each related record by nested `data`). An installation registers its own by tagging a service. Unknown names are a validation error of the file.
*Alternative:* PHP-only mapping per type. Rejected as the default: most fields are copied or converted in standard ways; the interface remains for the rest.

### Content tree
`ContentTreeBuilder` reads, for a page, all content elements in the default language that are live, not hidden, within their start and end time, not restricted to user groups and not deleted, in one query, ordered by `sorting`. Slots are filled by column (`colPos`, parent field 0), by parent field and column, or by relation field (child records loaded with `RelationHandler` from the field's TCA). Elements whose content type has no mapping are left out with everything nested in them. Every left-out element is counted by reason; the counts travel with the `PageDocument` to the controller, which adds them to the success message. Cycles through includes are cut at the first repetition.

### Ids
Items get `FortletIdGenerator::forUid('tt_content', uid)` (or the child table); included elements get an id derived from the including and the included record, so an element included on two pages has two ids.

### Rich text and links
Rich text is parsed with the DOM extension; every `a[href]` is resolved by `LinkResolver`: `t3://page` of the same site → the page's Fortlet path (slugs' last segments from the root, as the server builds it), of another site → the site router's URL; `t3://file` → the file's public URL; external, `mailto:` and `tel:` unchanged; anything else or unresolvable → the `a` is unwrapped. Fragments that name content elements are dropped. The `link` converter uses the same resolver for single link fields.

### Check against the target
`TargetClient` gets `types(Target): TypeList|Outcome`. `MappingCheck` compares the document's page type, item types and slot names with the list; the controller runs it per publish action before sending, and the console command `fortlet:mapping:check <site> [<target>]` runs it for the whole mapping. The list is read per action, not cached across requests, so a newly deployed template set is seen at once.

### Edited state
`PageStateResolver` takes as modification time the maximum of the page's `tstamp` and the `tstamp` of all content elements on the page, including deleted, hidden and nested ones (one grouped query for all pages of a tree request). Child records of relations are not included; editing them through the parent element updates the parent's `tstamp`.

### Mapper composition
`ConfiguredPageMapper` implements `PageMapper`: it lets `StructurePageMapper` build the structure and, when the site has a mapping file, adds type, data and slots. The service alias of `PageMapper` points to it. `isPublishable` stays cheap: it checks structure and that the mapping file is valid, not the content.

## Risks / Trade-offs

- [Large pages] → one query for all content of a page and one per relation field; checked with a page of the local installation with many elements.
- [Mapping and template set drift apart] → the check before every publish action and the console command name the mismatch; data mismatches are reported by the target as violations.
- [Content of included or related records changes without the page counting as edited] → documented; republishing updates the page.
- [Rich text may contain markup the frontend does not expect] → it is published as entered; sanitising is the frontend's or a custom converter's task.

## Migration Plan

No database changes. Sites without `fortletMapping` behave as before. A site becomes content-aware by adding the key and the file.
