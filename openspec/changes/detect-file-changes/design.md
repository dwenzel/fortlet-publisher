# Design

## Context

- `PageStateResolver::modificationTimes()` finds the newest `tstamp` of a page and its content elements in the default language. A page is edited on a target when that is later than the publication's `published_at`. The times are per page, not per target.
- Files reach published data in two ways:
  - `ImageReferences` reads the published references of a field, for `image` and `images`.
  - `FileAddresses` gives the address of every published file or processed file. It is used by the image converters and by `LinkResolver` for file links in rich text and link fields.
- Edits made in the backend save through DataHandler, which sets `tstamp` on `sys_file_reference` and `sys_file_metadata`, also when it marks a reference deleted.
- `ResourceStorage` updates the file index through `FileIndexRepository::update()`, which sets `sys_file.tstamp`. This happens for replacing, renaming, moving, new contents, and moving or renaming the folder above (checked in 13.4). A deleted file is removed from the index or marked missing.
- Publishing:
  - the Publish button always sends;
  - the queue sender and the scheduled run skip pages whose checksum is unchanged, without updating the publication.

## Goals / Non-Goals

**Goals:**
- Show pages as edited when a file or reference field they used changed, as far as that is known.
- Know this without knowing the mapping, so installation converters that map with the extension's converters are covered too.
- Leave the edit times of pages, content and other records unchanged.

**Non-Goals:**
- Republishing or queueing pages automatically.
- Translations of file metadata.
- Shared documents. They have no edited status today.
- Changes to other records themselves, apart from their file references.
- Changes made outside TYPO3's APIs that do not set the time stamps, such as direct SQL.

## Decisions

### Record what was used while mapping
`FileUsageCollector` is a shared service that collects what was used while a page is mapped:
- `ImageReferences::published()` reports the field it read: table, uid and field name of the default-language record. It also reports the file of each reference it returns.
- `FileAddresses::url()` reports the original file of every address it gives, for processed files too.

`ConfiguredPageMapper::map()` collects for the whole mapping. This includes data mapped from other records and the content tree. The result goes into `PageDocument::$files`, a `FileUsage` value with the file uids and the reference fields.

An installation's own `PageMapper` gets an empty `FileUsage`, unless it maps with the extension's converters inside the collector. The README says so.

- **Alternative: resolve usage afterwards from `sys_refindex` and `sys_file_reference`.**
  - Rejected. It finds references, but not which records the mapping actually published (related records, root pages of sections, data of installation converters).
  - It would also report files the mapping leaves out, for example videos excluded by `fileTypes`.

### Store usage per publication
A new table `tx_fortletpublisher_file_usage` has the columns `publication`, `file`, and `ref_table`, `ref_uid`, `ref_field`. Each row is either a file or a reference field.
- `recordSuccess()` replaces the rows of that publication.
- `recordRemoval()` and the removal of publications for deleted pages delete them.
- `SourcedEntry` carries the `FileUsage` of a page into `Publisher::batch()`.

### Confirm unchanged pages
A new column `confirmed_at` is set when the queue sender finds a page unchanged. The sender also replaces the page's usage then.

A page is edited when a change is later than `max(published_at, confirmed_at)`. This also ends the edited state of a page whose content was saved without changing its data. Today the queue cannot end that state.

`published_at` keeps meaning "data last sent". `ScheduledRun` only republishes pages whose times were reached, so it is left as it is.

### Compute file changes per publication with queries
`PageStateResolver` keeps the page and content times. For publications with usage rows, it adds the newest of:
- `sys_file_reference.tstamp` for references of recorded fields: matched on `tablenames`, `uid_foreign` and `fieldname`, including deleted ones, live and default or all languages;
- `sys_file_metadata.tstamp` of recorded files with `sys_language_uid = 0`;
- `sys_file.tstamp` of recorded files.

A recorded file without an index row, or marked missing, counts as changed now.

There is one query per kind, with the publication uids of the requested pages. So the page tree costs three more queries per request, not one per page.

- **Alternative: DataHandler hooks and resource event listeners that record "changed at" per page.**
  - Rejected as the main mechanism. It needs work during the editor's save to find the pages.
  - Edits by other APIs that still set the time stamps would be missed.
  - Deleted references are covered without a hook, because DataHandler marks them deleted and updates their `tstamp`.
- **Alternative: update the `tstamp` of the content that uses a file.** Rejected: it writes history and changes the "last modified" times editors see.

## Risks / Trade-offs

- **[Metadata re-extraction marks pages edited]**
  - Extractors that save metadata again, for example a scheduled index update, set `sys_file_metadata.tstamp` without a visible change.
  - Mitigation: the page shows as edited until it is published or confirmed. Publishing through a job confirms it without a request when the data did not change.
- **[Older publications are not tracked]**
  - Mitigation: documented. Publishing a section again, for example as a job, records its files.
- **[Larger status query]**
  - Mitigation: indexes on `publication`, `file` and the reference field. Only the publications of the visible pages are queried.
- **[Own page mappers]**
  - Mitigation: documented. The collector is public, so an own mapper can use it.

## Migration Plan

- The database compare adds the table and the column.
- No data migration. Files are recorded from each page's next publication or confirmation.
- Rollback: drop the table and the column. The status falls back to page and content times.
