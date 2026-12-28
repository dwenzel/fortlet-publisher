# Proposal

## Why

Records mapped under `records` (contacts, for example) are published as independent items. Today
their lifecycle is a mix. They are sent with the pages that refer to them, and an editor can publish
or remove them one by one. They stay on the target when no published page refers to them any more.
Editors cannot see whether a record is published unless they open its edit form, and nothing shows
which pages use it. Three problems follow:

- **Leftovers.** Items stay on the target after their last page is gone. For records with personal
  data, such as contacts, the target holds more than the site shows.
- **No overview.** Records usually lie in folders. No view shows their state, and nothing publishes
  all records of a folder.
- **No usage.** Editors who hide or delete a record do not learn which published pages lose it.

Some record types are selected by lists or views on the target by query, not by reference. They
need a lifecycle of their own. Other types exist only to be shown on pages, and they should follow
those pages.

## What Changes

- Each entry under `records` in the mapping file chooses a publishing mode with the new option
  `publish`:
  - `withPages`: the record is sent with the published pages that refer to it, and it is removed
    from a target when no published page there refers to it any more.
  - `own`: the record has its own lifecycle, as a page does. Editors publish and remove it, alone
    or for all records of a page or folder at once. It is still sent with a page that refers to it
    when the target lacks it or holds an older version, so that no page refers to an item the
    target does not hold. It is never removed because it is unused.
  - The default is `own`. That keeps today's behaviour for existing mapping files. The mapping check
    names every entry without an explicit mode, so that installations choose one.
- The publisher records which items each published page refers to, per target. This is its own
  usage table, as it already keeps one for files. When a job publishes a page without a
  `withPages` item, or removes the last page that referred to it, the same job removes the item
  after the pages. Scheduled runs remove `withPages` items that no published page refers to as a
  fallback.
- A console command fills the usage table from the pages already published, without sending
  anything. Until it has run for a target, no `withPages` item is removed there because it is
  unused.
- The Publish module lists the mapped records stored on the selected page or folder, below the page
  rows:
  - one table per mapped table;
  - state per target, as for pages;
  - for each record, a usage count such as "used on 12 pages, 9 published", with the list of those
    pages on demand, paged, published pages first;
  - for `own` records, the actions of pages, plus "Publish the listed records" for the whole
    folder or page;
  - for `withPages` records, state and usage, and only an "Update" action. It is offered when the
    item is on the target and was edited since. It sends the item without its pages.
- The page tree marks pages and folders that hold `own` records that are not published on a target,
  were edited since their publication, or failed.
- The edit form of a mapped record names the published pages that use it. When an editor hides or
  deletes a record that published pages still use, a warning names those pages and says that the
  item will be removed from the target.
- There are no changes to the Fortlet server and no new API. Usage comes from TYPO3's reference
  index, joined with the publisher's own page states, and from the usage table above.

## Capabilities

### New Capabilities
- `record-usage`: which pages use a record, in TYPO3 and on each target: the usage table of
  published references, its rebuild command, the counts and page lists the backend shows, and the
  warning on hide or delete.

### Modified Capabilities
- `independent-items`: the publishing mode per records entry, sending with pages per mode, removal
  of unused `withPages` items, publishing on one's own only for `own` records, and the checks of
  the option.
- `publishing-module`: records of the selected page or folder with state, usage and actions, and
  publishing all records of a page or folder.
- `publication-queue`: jobs that publish or remove the records of a page or folder, and removals of
  unused items in jobs.
- `page-tree-status`: an indicator for pages and folders that hold `own` records needing attention.
- `scheduled-publishing`: removal of unused `withPages` items as a fallback.

## Impact

- Mapping: new option `publish` under each `records` entry (`MappingParser`, `TypeMapping`,
  `CheckMappingCommand`).
- Database: a new table `tx_fortletpublisher_item_usage`. In `tx_fortletpublisher_job_entry`,
  new columns `source_table` and `source_uid` for record entries, next to `page`. In
  `tx_fortletpublisher_job`, a new selection kind for records of a page or folder. A database update is needed.
- Publishing: `Publisher`, `ReferencedItems`, `QueueSender`, `ScheduledRun` and `GoneItems` write
  the usage and remove unused `withPages` items.
- Backend: `PublishModuleController`, `PublishList` and templates; `PageTreeStatus`;
  `RecordPublishButtons` and `RecordContextMenuProvider` per mode; a DataHandler hook and a
  FormEngine notice for the usage warning; new labels (English and German).
- New console command `fortlet:usage:rebuild`.
- Documentation: the mapping reference, the module chapter, the upgrade notes.
- Related: refused entries in scheduled runs and scheduled batches. Both change how removals in
  runs are reported and batched, so the fallback removal follows whatever they decide.
