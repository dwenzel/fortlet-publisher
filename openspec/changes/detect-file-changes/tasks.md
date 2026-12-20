# Tasks

## 1. Recording what a page used

- [x] 1.1 Add `FileUsage` (file uids, reference fields as table, uid, field) and `FileUsageCollector`; report from `ImageReferences::published()` (the field of the default-language record), from the image converters (the file of each published image, after `fileTypes`) and `FileAddresses::url()` (the original file, also for processed files); verify with unit tests of the collector and functional tests that an image field, a file link in rich text, a related record's image and a root page's image read by an installation-style converter are reported, and that a file left out by `fileTypes` is not
- [x] 1.2 Collect in `ConfiguredPageMapper::map()` and carry the result in `PageDocument::$files` and `SourcedEntry`; an own mapper gives an empty usage; verify with functional tests of the mapped document
- [x] 1.3 Add the table `tx_fortletpublisher_file_usage` and the column `confirmed_at`; store the usage in `recordSuccess()` (replacing earlier rows), clear it on removal and when publications of deleted pages are removed; verify with functional tests of the repository
- [x] 1.4 Store the usage from every publishing path (Publish button, `Publisher::batch()` from the queue and the scheduled run); in the queue sender, an unchanged page sets `confirmed_at` and replaces its usage; verify with functional tests of each path

## 2. Status

- [x] 2.1 Extend `PageStateResolver`: per publication, the newest change of its reference fields (including deleted references), of its files' default-language metadata and of its files, a missing file counting as changed; compare with the later of `published_at` and `confirmed_at`; verify with functional tests of a crop change, a metadata change, a translated metadata change (not edited), a replaced file (`sys_file.tstamp`), a removed file, an added and a deleted reference of a related record, a file used elsewhere (not edited), an older publication without usage (not edited), and a confirmed page
- [x] 2.2 Check that the page tree and the Publish button show these pages as edited (the context menu shows no state), and that the number of queries of the page tree status does not grow with the number of pages; verify with the page tree and Publish button tests extended by one file case, and a statement count with a test driver middleware
- [x] 2.3 Verify that nothing is sent or queued and no edit time changes when a file changes (functional test with the fake client)

## 3. Documentation and integration

- [ ] 3.1 README: what counts as edited, recorded files, confirmation by jobs, older publications, own page mappers
- [ ] 3.2 In the local TYPO3 13.4 installation: publish a page with images, then change a crop, an alternative text in the file list, a German metadata translation and replace a linked file in the backend; check the page tree after each step; publish with a job and check that an unchanged page returns to published
- [ ] 3.3 `openspec validate --strict`, PHPStan, unit and functional tests, CI
