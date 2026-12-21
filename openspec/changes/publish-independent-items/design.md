# Design

## Context

- **Mapping:** `ContentTreeBuilder` maps the content of a page into embedded items.
  - Relation slots (`{ relation, type, data, slots }`) map related records to items of the slot's type, with ids from table and uid.
  - Included elements (shortcuts) get ids derived from the chain of including elements.
  - `RelationResolver` returns live, default-language, non-deleted records.
  - `RecordVisibility` decides what is left out and why.
- **Results:** `ConfiguredPageMapper` returns a `PageDocument` (document, files, left-out counts). The page's file usage is collected in one `FileUsageCollector` collection. Reports go to every open collection.
- **Publishing paths:** all send pages only.
  - `Publisher` records publications per source record and target, kind page or item, with a checksum.
  - The Publish button and the context menu (`PageActionController`) send one page with `publishPage()`.
  - The queue (`QueueSender`) and the scheduled run (`ScheduledRun`) send `SourcedEntry` lists through `Publisher::batch()`.
  - The scheduled run orders its entries with `BatchPlan`. The queue chunks job entries.
- **Client:** `HttpTargetClient` already implements the item endpoints and item batch entries.
- **Server contract (Fortlet API 1.0.0):**
  - A slot entry is an item or `{ "ref": id }`.
  - A reference must name a stored independent item, not an embedded one.
  - Removing an item removes every reference to it.
  - Within one batch, the server applies published items before the content that refers to them; across batches the order is the client's concern.
- **State:** the page state (`PageStateResolver`) compares edit times with the publication time, including file changes. Records only referred to do not count.

## Goals / Non-Goals

**Goals:**
- Map records of configured tables to independent items, and refer to them from slots.
- Send missing or changed items with the pages that refer to them, on every publishing path, in the right order.
- Publish and remove a record's item on its own, from its edit form and its context menu, with its state per target.
- Remove items of deleted, hidden or ended records in the scheduled run.

**Non-Goals:**
- Selections and the public query (lists picked by the server).
- Pagination by request parameter.
- Translations of items: items are mapped from default-language records, as related records are today.
- Bulk publishing of a folder's records, and queue jobs for records.
- References from one independent item to another.

## Decisions

### `records` section and `independent` slots

```yaml
records:
  tx_people:
    type: contact
    data: { name: name, email: email, photo: { field: image, as: image, data: { … } } }
content:
  types:
    contact:
      type: contacts
      slots:
        people: { relation: records, independent: true }
```

- **What an entry holds:** a `records` entry is a `TypeMapping` (type, data, slots) keyed by table.
- **What an independent slot allows:** only `relation` and `independent`. The type and data come from the table's entry, so the same record has the same item everywhere.
- **Mixed tables:** a slot relating records of several tables (group fields) works when each table has an entry.
- **Nesting:** slots inside a `records` entry may only embed (relation slots without `independent`). This avoids reference chains and cycles in this version.
- **Alternative considered:** `type` and `data` on the slot, as for embedded relation slots. Rejected, because two slots could then map the same record differently under one id.

### Ids are not chained

- An independent item's id is always `forUid(namespace, table, uid)`, also inside included elements.
- The chained id exists for embedded copies, so one element can appear on several pages. An independent item is meant to be one item wherever it appears.

### Items are mapped outside the page's file collection

- **During page mapping:** for an independent slot, `ContentTreeBuilder` emits `{ "ref": id }` and collects the referenced records. It deduplicates them by table and uid and keeps the left-out counts as for related records.
- **After the page's collection is closed:** `ConfiguredPageMapper` maps each referenced record with a new `ItemMapper`, in a collection of its own.
- **Why:** collections are nested and receive every report. Mapping the items inside the page's collection would record their files for the page, and an image change in a contact would then mark every page that shows it as edited. The spec says it must not.
- **Result:** `ItemMapper::map(table, uid|record, site, target)` returns an `ItemDocument` (source, fortletId, document, files). Its document is `{ id, type, name?, data?, slots? }`.
- **Shared code:** `ItemMapper` calls `ContentTreeBuilder::record()`, which builds the item with the same code as embedded items (`item()`), so both are mapped by the same rules.
- **`PageDocument`** gets `public array $items = []` (list of `ItemDocument`). The default keeps own page mappers working.

### Which items are sent

`ReferencedItems::due(Target, PageDocument): DueItems` compares each item with its publication record for the target. The result:
- `entries`: `SourcedEntry` of kind item for items without a successful publication there, or with another checksum, or with a recorded failure;
- `missing`: whether any of them had no publication record.

How the callers use it:
- **Button and context menu (`PageActionController`):**
  - With due items, it sends `[...items, page]` with `Publisher::batch()`: one request, and the server orders it. Without items it keeps `publishPage()`.
  - The answer to the editor is the page's outcome.
  - If an item failed, its message is added, and the item's failure is recorded on the item's publication.
- **Queue (`QueueSender`):**
  - Each page's due items are planned in front of the page, in the same chunk. A page and its items are never split across batch requests.
  - The batch size counts pages and items. A page with more items than the batch size goes into a batch of its own.
  - Items already planned in the run are not planned again; a set keyed by table and uid is kept per run and target.
  - An unchanged page is confirmed without a request only if `missing` is false. If only items changed, they are sent alone and the job entry counts as sent when they succeed.
  - Item outcomes are recorded by `Publisher::batch()`. They do not settle job entries.
- **Scheduled run (`ScheduledRun`):**
  - Pages it publishes or republishes carry their due items. `BatchPlan` gets a level for items that sorts before every page level, so items reach the same or an earlier batch.
  - Item outcomes are recorded but not counted as pages.

### Records on their own

- **AJAX route:** `fortlet_publisher_record` with table, uid, target and action (`publish` / `remove`).
  - It checks the token, the target permission, that the table has a `records` entry in the mapping of the record's site, and that the record is visible.
  - It sends the item with `Publisher::publishItem()` or `removeItem()`.
  - The site is found from the record's pid. Records on pid 0 or outside a site are refused.
- **Edit form:** the existing `AddPublishButtons` listener also handles edit forms of a single record of a mapped table. It offers the same split button per target, with the record's state.
- **Context menu:** a new provider for records of mapped tables, in the list module.
- **State:** a `RecordStateResolver` computes not published, published, edited or failed.
  - Edited means the record's `tstamp` is later than `currentSince()`, or one of its recorded files changed.
  - The file-change queries of `PageStateResolver` are extracted into a shared service and used by both resolvers.

### Removing items of records that are gone

`GoneItems::select(Site, targetIdentifier)` returns item publications of that site and target whose record:
- no longer exists, or is deleted;
- is hidden, or its end time is reached, using the table's `enablecolumns`;
- belongs to a table that has no `records` entry any more.

It runs one query per table with publications, with the uids in chunks. A site whose mapping file is missing or invalid has no gone items, so that a broken file does not remove every item.

The scheduled run adds these removals after all publications, so pages that drop the reference are written first, and counts them as `REMOVED_ITEMS` in the report. Start times and user groups are not reasons: a record waiting for its start time stays until it is replaced.

### Publication records

- Items use `tx_fortletpublisher_publication` with kind `item` and the existing unique key (source table, uid, target). No schema change.
- Item file usage is stored like a page's. `recordRemoval` already deletes it.

## Risks / Trade-offs

- **A changed item is visible on every page at once.**
  - This is intended, but it bypasses the page-by-page review that embedded copies had.
  - Mitigation: items are only sent with an explicit publication of a page or of the record. Nothing is sent automatically except removals.
- **Removals by the scheduled run cannot be undone.**
  - Hiding a record removes its item from every page on the next run.
  - That matches the existing rule for pages that end. Showing the record again needs a publication.
- **Larger batch requests.**
  - A page with many new items makes its batch request larger.
  - Batches count items toward the configured batch size, so the size of a request stays bounded as before. The API documents no limit of its own.
- **The target can lose an item without the publisher knowing,** for example when it is removed by hand on the server.
  - The publication record then claims it is published, and pages refer to a missing item. The server rejects them with a reference that does not resolve.
  - Recovery: publish the record on its own. The message of the rejected page names the item.
- **A mapping change switches a slot from embedded to independent.**
  - Every page with that content changes its data and is sent again on its next publication. The embedded copies disappear with the new page version.

## Migration Plan

- No database change.
- Installations opt in per slot with `independent: true` and a `records` entry.
- Template sets have to define the referenced item types before the mapping check passes.

## Open Questions

- Should a page's state show that a referenced item is edited or not published? The spec says no for now. This can be revisited once editors work with it.
