# Proposal

## Why

Every record the publisher sends today is embedded in a page: content elements and their related records are copies inside each page that shows them. Some records are not content of one page. A person's contact details, for example, appear on many pages and are maintained in a folder. As embedded copies, every page that shows such a record has to be published again after the record changes, and pages that have not been published again show outdated data.

The Fortlet server keeps such records as independent items. An item is stored once and referenced from any number of slots, and a new version shows on every page at once. The client already speaks the item endpoints, but nothing maps or sends independent items yet.

## What Changes

- New section `records` in the mapping file:
  - It maps the records of a table to an item type, with data and slots, in the way content types are mapped.
  - A record mapped there is published as an independent item, with the id derived from its table and uid.
- A relation slot can refer to independent items: `{ relation: <field>, independent: true }`.
  - The slot then holds references (`{ "ref": id }`) to the related records instead of embedded copies.
  - The related records are mapped by their `records` entry.
  - Related records of a table without an entry are left out and counted, like unmapped content elements.
- Publishing a page also sends the items it refers to:
  - an item that the target does not hold yet, or whose data differs from its last publication there, is sent in the same batch, before the page;
  - an unchanged item is not sent again.
  - This applies to the Publish button, the context menu, the queue and the scheduled run.
  - The Publish button and the context menu send the page and its items in one batch request.
- Records of a mapped table can also be published and removed on their own:
  - from the header bar of their edit form and from their context menu, per target;
  - with their state per target, as for pages.
- Items stay on the target when no page refers to them any more.
  - The scheduled run removes the item of a record that was deleted or hidden, or whose end time has passed.
  - An editor can remove an item explicitly.
- The mapping check reports `records` entries for tables without TCA, item types the target does not define, and `independent` slots that are not fed from a relation.

Not part of this change:
- Lists of records picked by the server (selections).
- Pagination of lists by a request parameter.
- Translations of independent items.
- Publishing all records of a folder in one step.

## Capabilities

### New Capabilities
- `independent-items`: mapping records of a table to independent items, references in slots, sending items with the pages that refer to them, publishing and removing records on their own, their state per target, and removing the items of deleted or hidden records.

### Modified Capabilities
- `manual-publishing`: publishing one page also sends the items it refers to, if they are missing or changed on the target.
- `scheduled-publishing`: the scheduled run removes the items of records that were deleted, hidden or ended.
- `publication-queue`: queued pages are sent with the items they refer to.

## Impact

- Code:
  - `MappingParser`, `MappingConfiguration`, `SlotMapping` and `TypeCheck` read and check the `records` section and `independent` slots.
  - `ContentTreeBuilder` emits references and collects the referenced records.
  - `PageDocument` and `ContentTree` carry the mapped items of the page.
  - A new item mapper maps one record to its item document.
  - `Publisher`, `PageActionController`, `QueueSender` and `ScheduledRun` send items with pages.
  - New backend entry points for records: an edit form button, a context menu provider and an AJAX route, with a state resolver for records.
- Publication records: items use the existing publication table with kind `item`. Their file usage is recorded as for pages.
- Own page mappers: `PageDocument` gets a new optional property, so existing implementations keep working.
- Published data: pages whose mapping switches a slot to `independent` change their data. They are sent again on their next publication.
- Fortlet server: no change. The batch endpoint already applies published items before the content that refers to them.
- Template sets have to define the item types used in `records`. The mapping of an installation is not part of this change.
