## Why

Editors can publish a page, or a page with its subpages, from the page tree, its context menu and the header bars of the edit form, the page module and the list module. The page tree shows one state indicator per page. What is missing is a view of a whole branch: which pages of a subtree are not published on a target, edited since, failed or queued, and a way to act on exactly those pages. Today an editor has to open each page's indicator, or publish the whole subtree again, which also resends pages that have not changed.

## What Changes

- A new backend module "Publish" (German "Veröffentlichen") in the Web group, with the page tree as navigation, like the page and list modules.
- For the page selected in the tree, the module lists the page and its subpages down to a chosen depth (1, 2, 3 or 4 levels, or all levels), in the default language or one language of the site, paged.
- Each row shows the page's state on each target the editor may publish to, as the page tree indicator derives it: not published, published, edited since, failed (with the reason), queued for publication or removal, waiting for the start time. It also shows when the page was last published there.
- Above the list, counts per target for the listed subtree: how many pages are in each state.
- A filter by target and state, for example "edited or failed on Production".
- Actions per target:
  - "Publish with subpages" and "Remove with subpages" open the existing depth dialog of the context menu and enqueue a job in the existing queue.
  - "Publish the listed pages" enqueues one job with exactly the pages the filter lists, after the same dialog shows how many pages it covers and which are left out.
- Jobs of listed pages are shown in the toolbar item as such, instead of a depth.
- The module sends no requests to targets and maps no pages to show the list; the state comes from the publisher's records, as for the page tree.
- Access: the module is granted to backend groups through the module permissions. A user sees only the targets they may publish to and only the pages they may see.

Out of scope: automatic batch publishing, independent items (records published as items) in the module, and publishing from the module directly without the queue.

## Capabilities

### New Capabilities

- `publishing-module`: the backend module, its list, counts, filter and actions.

### Modified Capabilities

- `publication-queue`: a job may cover a chosen set of pages instead of a page with a depth; the toolbar shows such a job accordingly.

## Impact

- New: module registration (`Configuration/Backend/Modules.php`), a controller with a Fluid template, a service that reads the subtree with states (from `PageStateResolver` and the queue), a JavaScript module for the filter and the actions, labels in English and German.
- Reused: `SubtreeSelector`, `PagesAbove`, `QueueRepository::enqueue()`, the depth dialog (`queue-dialog.js`), `PublishPermission`, `PageStateResolver`, the scheduler command. No second queue and no second sender.
- `QueueController`: a new action to count and enqueue a chosen set of pages, with the same permission and access checks as for a subtree.
- Database: one column on the job table to mark a job of chosen pages (`database:updateschema`).
- Toolbar item (`JobList`): the label of a job of chosen pages.
- Documentation: a new editors' page for the module with a screenshot, the permissions page (module access), `CHANGELOG.md`.
- Supported on TYPO3 13.4 and 14; tested in a TYPO3 13.4 installation and with the functional tests on both.
- No change to the Fortlet contract and no change to what is sent.
