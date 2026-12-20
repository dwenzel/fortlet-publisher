# Tasks

## 1. Page mapping

- [x] 1.1 Require `typo3/cms-backend` with the same constraint as `typo3/cms-core`; verify `composer validate`, the install matrix in CI and PHPStan
- [x] 1.2 Add the `PageMapper` interface (map a page uid to a document and its record reference, check publishability) and `NotPublishable` with a label key and arguments; alias the interface to the built-in mapper in `Services.yaml` and make it public
- [x] 1.3 Implement the built-in structure mapper: live default-language row, publishability (not a link, shortcut, mount point, backend section, spacer, folder or recycler page; not hidden, not deleted, site with namespace), id, parent id, name, slug from the last path segment (rejected if outside `[a-z0-9-_]`), root flag and empty slug for the site root, metadata title and description, locale `language-COUNTRY` on the root only, no type, data or slots; verify with functional tests on a page fixture for every scenario in spec `page-mapping`

## 2. Publish action

- [x] 2.1 Add `PublicationRepository::findForSources(table, uids)` returning the records of many sources for all targets in one query; verify with a functional test
- [x] 2.2 Add the AJAX route and `PageActionController` (publish and remove one page on one target): checks for backend user, target of the page's site, permission and page access; refusals without calling the client; JSON answer with title, message and violations from `locallang.xlf`; verify with functional tests using a fake target client for success, each outcome kind, not publishable, no permission, unknown target, page outside the mounts, and that no answer contains the API key

## 3. Context menu

- [x] 3.1 Add the context menu item provider with a "Fortlet" submenu and "Publish to <label>" / "Remove from <label>" per permitted usable target; no publish entry for pages that are not publishable; verify with functional tests for the scenarios in spec `manual-publishing` (editor with one of two permissions, admin, site without targets, folder)
- [x] 3.2 Add `Configuration/JavaScriptModules.php` and the ES module that posts to the route, shows the notification and refreshes the page tree; verify manually in the local TYPO3 13.4 installation

## 4. Page tree status

- [x] 4.1 Add the listener for `AfterPageTreeItemsPreparedEvent` that adds one status indicator per page with records: per permitted target published / edited since publication (page `tstamp` after `published_at`) / failed, severity error > warning > info, one query per tree load and no mapping; verify with functional tests for every scenario in spec `page-tree-status`

## 5. Documentation and integration

- [x] 5.1 Document publishing from the page tree in the README (entries, permissions, status, the structure-only built-in mapping and how to replace it)
- [x] 5.2 In the local TYPO3 13.4 installation against the Fortlet test server: publish the site root and a subpage from the context menu, read both from the server, see the status in the tree, edit a page and see "edited", trigger a rejection (subpage below an unpublished parent) and a removal; verify the notifications
- [x] 5.3 Run `openspec validate publish-from-page-tree --strict`, PHPStan, unit and functional tests, and confirm all CI jobs pass
