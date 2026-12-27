## Context

The extension already has everything the module acts with:

- `SubtreeSelector` walks a page's subtree with the user's access, per language, and splits it into pages that can be offered and pages left out with reasons. `Subtree` gives the pages and left-out counts per depth.
- `PagesAbove` finds the pages above a page that are not on a target.
- `QueueRepository::enqueue()` takes any set of pages with their level and replaces pending entries of the same pages; the scheduler command (`QueueSender`) sends them in batches.
- `QueueController` (AJAX route `fortlet_publisher_queue`) counts and enqueues for a page with a depth, and lists and cancels jobs; `queue-dialog.js` is the depth dialog; `queue-toolbar.js` and `JobList` show the jobs.
- `PageStateResolver::forPages()` derives the state per page and target from the publication records without mapping; `QueueRepository::pendingFor()` gives queued actions; `PageTreeStatus` combines both, with `StateLabels`, for the page tree.
- `PublishPermission` decides per target; admins may publish to every target.

The module adds a view over these, not a second way of publishing.

## Goals / Non-Goals

**Goals:**
- One place to see the state of a branch on each target and to act on all of it or on the pages in certain states.
- The same rules as the existing actions: same permission and access checks, same queue, same dialog, same left-out reasons.
- Cheap to show: no mapping and no requests to targets for the list.

**Non-Goals:**
- Automatic batch publishing.
- Independent items in the module.
- Sending from the module directly; every action goes through the queue.
- Exact publishability per row. Whether a page can be offered needs mapping; the list shows the recorded state, and the dialog, which maps, says which pages are left out.

## Decisions

### Module registration
`Configuration/Backend/Modules.php` registers `web_fortletpublisher`, labelled "Publish" ("Veröffentlichen" in German), in the `web` group with `navigationComponent` `@typo3/backend/tree/page-tree-element`, `access` `user`, and a route to one controller action. Module access is then granted per backend group in the usual way; in addition the module shows nothing to users who may publish to no target. Both TYPO3 13.4 and 14 accept this registration. Rendering uses `ModuleTemplateFactory` and a Fluid template, as core modules do, so the docheader and the language menu behave like in the page module.

Alternative: an Extbase module. Not chosen: the extension has no Extbase parts, and a plain controller keeps routing and access checks in one place.

### State of a row: one shared builder
The per-target state of a page (published, edited, failed, waiting, queued) is computed today inside `PageTreeStatus`. The decision is to move that combination into a small service, used by both the page tree and the module, that returns per page and target a state value object (state, queued action, time of last publication, failure text). `PageTreeStatus` keeps building its indicator from it, so the page tree and the module cannot disagree.

### Reading the subtree
The module walks the subtree with the same walk as `SubtreeSelector` (made reachable as a public method returning uids and levels in tree order, with access and folder handling unchanged), without the publishability check. States are resolved for all pages of the chosen depth in chunks (the resolver already queries with `IN` lists), so the counts cover the whole subtree; only the page of rows shown is rendered. For a subtree of about 2,000 pages this is a handful of queries.

Paging is server side: 100 rows, `page`, `depth`, `language`, `target` and `states` as query parameters of the module URL, so the browser history and reloads keep them. The filter is also stored in the user's module data (`moduleData`) so it stays when another page is selected in the tree.

### Actions
- "Publish with subpages" and "Remove with subpages" call the existing `queue-dialog.js` with the selected page, target and the module's depth preselected. No new server code.
- "Publish the listed pages" posts the page, target, depth, language and states, not a list of uids. The server recomputes the listed pages from these at the time of the request (so a list of thousands of uids is never sent, and the job matches the state at confirming), runs them through the publishability check of `SubtreeSelector` for the left-out counts, and enqueues them with their levels. The dialog uses the same component as the depth dialog in a mode without the depth choice. New `QueueController` actions: `countListed` and `enqueueListed`, with the same checks as `count` and `enqueue`.

### Marking a job of chosen pages
`tx_fortletpublisher_job` gets a column `selection` (small int, 0 by default): 0 for a page with its subpages, 1 for chosen pages. The job's `page` is the selected page, its `depth` the module's depth. `JobList` labels a job with `selection = 1` as "N chosen pages below <page>". Alternative: a negative depth. Not chosen: the column is unsigned and the meaning would be hidden.

### Refreshing
The module's JavaScript reloads the list after an action and, while rows show a queued state, asks the existing `jobs` action of the queue route at the toolbar's interval and reloads when the pending jobs of the shown target change. No new polling endpoint.

## Risks / Trade-offs

- [The list may show a page as "edited" that the dialog then leaves out, for example because it is hidden] → The dialog names the left-out pages and reasons, as for subtrees; the documentation says the list shows recorded state.
- [Large subtrees on "all levels"] → States are read in chunks for counts; rows are paged. If the walk itself becomes slow for very large trees, the counts can be limited to the chosen depth, which is already the default of 1 level.
- [Moving code out of `PageTreeStatus`] → Covered by the existing page tree tests, which must keep passing unchanged.
- [Interface changes reach the running scheduler] → Constructor changes of services used by the command are checked in a TYPO3 13.4 installation with the scheduler task running.

## Migration Plan

`database:updateschema` adds the column; existing jobs get 0 and are shown as before. No data migration. Rollback: the column can stay; older code ignores it.

## Open Questions

None at the time of writing; the scope questions (filter with "publish the listed pages", removal with subpages, pages only) were answered by the maintainer.
