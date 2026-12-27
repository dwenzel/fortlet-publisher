## Context

The tree view (`module-tree-view`, archived 2026-12-27) took its markup from Web > Info > "Pagetree overview". The core's `treeline-icon` is 54px high, with negative vertical margins that bridge a single-line cell. The module's state cells had two lines (badge and "published …"), and its buttons were taller, so the rows grew and the lines broke.

## Decisions

**One line per row.** State icons in place of badges, and the time of publication in its own column, keep every cell one line high. The title cell has `col-title-flexible nowrap`, as in the Info module.

**State icons.** These are core icons, coloured with the backend's text utility classes:

| State | Icon | Colour |
|---|---|---|
| not published (never, or removed) | `actions-circle` | secondary |
| published | `actions-check-circle` | success |
| edited since publication | `actions-document-edit` | warning |
| failed (text with the kind and message) | `actions-exclamation-circle` | danger |
| queued for publication | `actions-arrow-up-alt` | info |
| queued for removal | `actions-arrow-down-alt` | info |
| waiting for the start time (text with the time) | `actions-clock` | info |

A page shows its state icon, followed by the queued and waiting icons when they apply. Each icon has the state's text as `title` and in a `visually-hidden` span. "Removed" is not a separate state: a removed page is "not published", as in the page tree.

**Action icons.** "Publish" is `actions-cloud-upload` and "Unpublish" is `actions-cloud-slash`, a pair from the cloud set, everywhere: the module's buttons, the context menus of pages and records (alone and with subpages; the text tells them apart), and the buttons of the edit form. The trash bin (`actions-delete`) read as deleting the page. The preferred pair `actions-cloud-check` / `actions-cloud-close` exists only from TYPO3 14, so it cannot be used while the extension supports 13.4. So that a button never looks like a state, the queued states use blue arrows instead of the cloud icons. The context menu's group is labelled "Publish" in place of "Fortlet".

**One target in the table.** State, time of publication and actions all refer to the target chosen in the filter, which defaults to the first one, so the headings are just "Status" and "Published" and the target's name stays in the select above. The cards keep the counts per target. Showing a column pair per target made the headings need the target's name and widened the table.

**Context menu.** The page icon is wrapped with `BackendUtility::wrapClickMenuOnIcon()` when the user may edit the page, as the Info module does. The module loads `@typo3/backend/context-menu.js`.

**Why "Publish" is deactivated.** For each shown row that would offer "Publish", the list asks `PageMapper::refusal()`, the same check the queue and the single-page action use, and shows its text. This costs about 1 ms per page and is limited to the at most 1,000 shown rows. The button is marked with `aria-disabled` and dimmed, not given the `disabled` attribute, so its title still shows on hover. It has no action.

**TYPO3 14 APIs.** On TYPO3 14 the module calls `setPageBreadcrumb()` and `checkRecordEditAccess()`; on 13.4 it calls `setMetaInformation()` and `recordEditAccessInternals()`. PHPStan ignores the "undefined method" errors for these two methods in this file only when it runs on 13.4.

## Risks / Trade-offs

- [The refusal check per row adds time for large unpublished trees] → It runs only for shown rows that offer "Publish"; measured in the installation before the PR.
