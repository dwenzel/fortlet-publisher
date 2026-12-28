# Tasks

## 1. Publishing mode in the mapping

- [x] 1.1 Parse `publish: withPages | own` on `records` entries (default `own`) into `TypeMapping`; unit tests in `MappingParserTest` for both values, the default and an invalid value
- [x] 1.2 Extend `fortlet:mapping:check`: report invalid values, give a notice for entries without `publish`; functional test in `CheckMappingCommandTest`
- [x] 1.3 Document the option, its default and the trade-off in the mapping reference (Documentation), and add an entry to the upgrade notes

## 2. Recorded references of published pages

- [x] 2.1 Add `tx_fortletpublisher_item_usage` (target, page_publication, item_table, item_uid) to `ext_tables.sql`; database update runs in the functional test setup
- [x] 2.2 Write the item usage when `Publisher` records a page publication, replace it on republication, delete it on removal, keep it when a page is not sent because unchanged; functional tests in `PublisherTest`
- [x] 2.3 Record per target that its references are complete (after the rebuild or the first publication after the update) and expose it to the removal logic; functional test
- [x] 2.4 Console command `fortlet:usage:rebuild [site] [target]` that maps published pages without sending and records their references, with a report; functional test with fixtures of published pages, and documentation of the command

## 3. Removal of unused withPages items

- [x] 3.1 Add `source_table` and `source_uid` to `tx_fortletpublisher_job_entry`; existing queue tests still pass, with page entries keeping `source_table` empty
- [x] 3.2 In `QueueSender`, collect the items named by the old references of the job's pages and, after the last page entry per target, append and send removal entries for `withPages` items no usage row names; functional tests for "last page removed", "reference dropped", "referred again later in the same job" and "own item stays"
- [x] 3.3 Extend `GoneItems` with unused `withPages` items on targets whose references are complete, and report targets whose references are not; functional tests in `ScheduledRunTest`, including the report line
- [x] 3.4 Update the documentation of scheduled runs and of independent items

## 4. Single record actions per mode

- [x] 4.1 `RecordPublishButtons` and `RecordContextMenuProvider`: publish and remove for `own`, only "Update" for `withPages` when on the target and edited; `RecordActionController` refuses publish and remove for `withPages` records; functional tests for buttons, menu and controller
- [x] 4.2 Labels (English and German) for "Update on <target>"; documentation of the edit form entries

## 5. Record usage in the backend

- [x] 5.1 Usage query service: counts per record and target from `sys_refindex` (direct and one level of included elements) joined with page publications, grouped per table for a set of uids; functional tests with fixtures for direct use, inclusion, hidden and deleted pages, translations
- [x] 5.2 Paged page list of one record (published first, then title) as an AJAX route with permission checks; functional test of the route
- [x] 5.3 Edit form notice (FormDataProvider) naming up to five published pages per target with a link to the full list; functional test of the provider
- [x] 5.4 DataHandler hook: warning flash message after hiding or deleting a used record, naming pages and the removal at the next run; no message for unused records; functional tests for hide, delete, unused
- [x] 5.5 Documentation of usage counts, the reference index dependency and the warning

## 6. Records in the Publish module

- [x] 6.1 `PublishList`: records section per mapped table for the selected page or folder, default language, user restrictions, paging by 50, filter by target and state; functional tests in `ModuleRecordsTest` for a folder, records on an ordinary page, an unmapped table, paging and the filter
- [x] 6.2 Record rows: state per target, usage count with the page list on demand, actions per mode with the page action buttons; functional tests; the extension has no JavaScript tests, so the scripts get a syntax check and the usage dialog a browser check (8.2)
- [x] 6.3 Jobs of chosen records: `selection` kind for records, enqueue from "Publish the listed records" with the dialog counting left-out records by reason, sending via the single-record path in batches, toolbar text "N records of <page>"; functional tests in `QueueRecordsTest`
- [x] 6.4 Labels and the module chapter of the documentation, including records on ordinary pages; the extension has no German interface labels yet, so German follows with their translation as a separate task

## 7. Page tree indicator for records

- [x] 7.1 `PageTreeStatus`: grouped query per mapped `own` table over the pages of a tree batch, merged with the page's own indicator by severity, text with counts per target; functional tests for a folder with new and edited records, a folder of `withPages` records, and merged severities
- [x] 7.2 Documentation of the indicator

## 8. Verification

- [x] 8.1 Run the whole suite (unit, functional, PHPStan, coding standards) and `openspec validate --all --strict`; all pass
- [x] 8.2 In a test installation: switch one records entry to `withPages`, run the rebuild, remove a page that alone used a record and see the record removed (checked with the page action, which sends at once, and the next scheduled run; removal by the same job is covered by the functional tests); check the module, the tree and the warning in a browser
