## 1. Tree rows

- [x] 1.1 `SubtreeSelector::tree()`: return the full page row, and the rows of never-published page types marked as such instead of leaving them out; verify with a functional test on the existing subtree fixture (folder kept with its kind, pages below at their level).
- [x] 1.2 `PublishList`: rows in tree order with a kind (page, structure, context), pruned to the paths to shown pages, with tree-line data (line types of the levels above, last child); verify with functional tests: folder with and without pages below, untranslated page with a translated subpage, ancestor of a filtered page.
- [x] 1.3 Counts and `listed()` take only page rows; verify that the existing counts and listed tests still pass unchanged, and that a context row is not in `listed()`.
- [x] 1.4 Row limit of 1,000 in tree order with the total; remove paging and `rowsPage` from `ListQuery` and `ListResult`; verify with a functional test of a tree larger than the limit (counts over all, rows cut, total given).

## 2. Rendering

- [x] 2.1 Template: tree table with `treeline-container` / `treeline-icon-*` markup and the core page icon (`IconFactory::getIconForRecord`, small) with title, `aria-label` and `role="img"` from `getRecordIconAltText`; remove the hidden badge and the paging; verify with a functional test asserting the markup for a hidden page with an end time.
- [x] 2.2 Dimmed structure and context rows without states or actions; verify in the controller test.
- [x] 2.3 Limit note and "Publish the listed pages (N)" with the total; verify in the controller test.
- [x] 2.4 Labels for the note, the structure rows and the per-page actions; remove the paging labels; verify the xlf parses and no template uses a removed key.

## 3. Per-page actions

- [x] 3.1 Action column for the filter's target with "Publish to …" / "Unpublish from …" icon buttons by state; none on structure and context rows; verify in the controller test for each state.
- [ ] 3.2 `publish-module.js`: buttons call the existing page action route, show the outcome as a notification, reload the module and restore the scroll position; "Unpublish" asks for confirmation first, naming the page, the target, the removal of translations, and the published subpages when there are any; check in a backend by hand.
- [x] 3.3 The data for the confirmation: whether the page has published subpages on the target, from the publication records; verify with a functional test.

## 4. Checks and documentation

- [x] 4.1 Measure the module for the root of the CMS copy with all levels (about 2,200 pages): reading and rendering time; keep it under one second, else lower the limit.
- [x] 4.2 PHPStan, unit and functional tests on TYPO3 13.4 and 14.3; render the documentation.
- [x] 4.3 Documentation: the editors' page on the module (tree, icons, dimmed rows, limit, per-page actions) and the CHANGELOG.
- [ ] 4.4 Check in the CMS copy that scheduler task 21 stays OK.
