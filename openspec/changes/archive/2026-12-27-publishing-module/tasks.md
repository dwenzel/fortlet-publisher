## 1. Shared page state

- [x] 1.1 Extract the per-target combination of publication state, queued action and waiting from `PageTreeStatus` into a service returning a value object per page and target (state, queued action, last publication time, failure text); `PageTreeStatus` uses it.
- [x] 1.2 Unit tests for the new service; existing page tree tests pass unchanged.

## 2. Subtree listing

- [x] 2.1 Make the subtree walk of `SubtreeSelector` available as uids with levels in tree order, per language, with access and folder handling unchanged.
- [x] 2.2 Service for the module list: rows for depth, language, target and state filter, counts per target and state for the whole listed subtree, paging of 100 rows.
- [x] 2.3 Functional tests: depth, translations, folders, access, counts, filter, paging.

## 3. Jobs of chosen pages

- [x] 3.1 Column `selection` on `tx_fortletpublisher_job` (`ext_tables.sql`); `QueueRepository::enqueue()` takes it; `Job` reads it.
- [x] 3.2 `QueueController` actions `countListed` and `enqueueListed`: recompute the listed pages from page, target, depth, language and states; publishability check and left-out reasons as for subtrees; pages above as in the depth dialog; same permission and access checks.
- [ ] 3.3 `JobList` label for a job of chosen pages (English and German).
- [x] 3.4 Functional tests: only listed pages are queued, pages hidden meanwhile are left out, refused without permission or access, toolbar label.

## 4. Module

- [x] 4.1 Register the module `web_fortletpublisher`, labelled "Publish" ("Veröffentlichen" in German), with the page tree as navigation; module icon; labels in English and German.
- [x] 4.2 Controller and Fluid template: messages for no page and no target, depth and language choice, counts, filter, table with state per target and time of last publication, paging.
- [x] 4.3 JavaScript: open the depth dialog for publish and remove with subpages; dialog for "Publish the listed pages"; reload after actions and while rows are queued.
- [x] 4.4 Functional tests for the controller: access, targets shown per permission, rows and counts rendered.

## 5. Documentation and checks

- [ ] 5.1 Editors' documentation: a page for the module with a screenshot; links from the pages on subpages and state.
- [x] 5.2 Permissions page: module access for groups; `CHANGELOG.md`.
- [x] 5.3 Run unit and functional tests on TYPO3 13.4 and 14, PHPStan and the coding standard checks.
- [ ] 5.4 Check in a TYPO3 13.4 installation: schema update, the module with a real page tree, a job of listed pages sent by the scheduler task, and the scheduler task still running without errors.
