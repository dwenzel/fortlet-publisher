## Context

The module (change `publishing-module`, archived 2026-12-27) renders the rows of `PublishList::list()`. These come from `SubtreeSelector::tree()` in tree order, with level, title and hidden flag, and are cut into pages of 100 rows. Never-published page types are left out of the rows; their subpages keep their level.

TYPO3's Web > Info > "Pagetree overview" (`PageInformationController`, EXT:info) draws a tree table with plain markup:

- a `div.treeline-container` in the title cell;
- one `span.treeline-icon` per level: `treeline-icon-line` or `treeline-icon-clear` for the levels above, then `treeline-icon-join` or `treeline-icon-joinbottom` for the last child;
- the page icon from `IconFactory::getIconForRecord('pages', $row, IconSize::SMALL)`, wrapped in a `span` whose title is `BackendUtility::getRecordIconAltText($row, 'pages')`.

The classes are in the backend's stylesheet, which every backend module loads. All of this is the same in TYPO3 13.4 and 14.3. EXT:info is not required: the module produces the same markup itself.

## Goals / Non-Goals

**Goals:**

- Rows that look like the core: page icon with overlays, tree lines.
- Whole branches, never split across pages of rows.
- Context for filtered pages without changing what the actions send.

**Non-Goals:**

- A second, interactive tree (expanding, collapsing, drag and drop).
- Records other than pages.
- Changes to counts, filter semantics, dialogs or jobs.

## Layout

The module after the change, for "Services" with all levels on two targets, filtered on Production by "edited since publication":

```
Services
[Depth: all levels v] [Language: Deutsch v] [Target: Production v] [x] not published [ ] published [x] edited ... [Show]

+- Preview -------------------------+  +- Production ----------------------+
| not published 3 · published 30 ·  |  | not published 3 · published 30 ·  |
| edited 6 · failed 1               |  | edited 6 · failed 1               |
| [Publish with subpages]           |  | [Publish with subpages]           |
| [Remove with subpages]            |  | [Remove with subpages]            |
|                                   |  | [Publish the listed pages]        |
+-----------------------------------+  +-----------------------------------+

Page                           | Preview          | Production             | Production actions
-------------------------------+------------------+------------------------+-------------------
[i] Services                   | published 26.12. | published 26.12.       |                     (context, dimmed)
├─ [i] Offer                   | published 26.12. | edited (pub. 20.12.)   | [^] [x]
├─ [f] Downloads               |                  |                        |                     (folder, dimmed)
│  └─ [i] Price list           | edited           | edited (pub. 20.12.)   | [^] [x]
└─ [i] About us                | published 26.12. | published 26.12.       |                     (context, dimmed)
   └─ [h] Team                 | not published    | edited (pub. 01.12.)   | [^] [x]
```

- `[^]` "Publish to Production" and `[x]` "Unpublish from Production" are core icon buttons (`btn btn-default btn-sm` with core action icons), as the record list shows them. The action column belongs to the filter's target; without a state filter the filter still has a target (the first one unless chosen), so the column is always there.

- `[i]`, `[f]`, `[h]` stand for the core page icon with its overlays; hovering shows the core tooltip (id, hidden, start, end, …).
- Dimmed rows (CSS opacity, as the core uses for disabled rows) have no buttons and are not counted. Without a filter, only structure rows (folders and other never-published types) are dimmed.
- When the tree is cut at the limit, a note above the table reads: "Showing 1,000 of 2,163 pages. Choose fewer levels or a page further down to see the rest." The counts above still cover all 2,163, and the action reads "Publish the listed pages (2,140)" with the total.

## Decisions

**Alt text stays readable.** The icon is wrapped like the Info module's: `<span title="…">` with `BackendUtility::getRecordIconAltText($row, 'pages')`, plus `aria-label` with the same text and `role="img"`, so the hidden, start/end time and access information that the old "hidden" badge partly showed is still readable as text.

**Markup of the core, not a core class.** The Info module builds its tree inside a protected controller method; there is no reusable view helper. The module produces the same `treeline-*` markup in its own Fluid partial, from fields the list computes: for each row, the list of line types for its ancestors and whether it is the last child. Alternative: a JavaScript tree component (`@typo3/backend/tree/...`). Rejected: these are interactive trees bound to their own data providers, they would be a second tree, and their API differs between 13 and 14.

**Icons from `IconFactory::getIconForRecord`.** It needs the page record with the fields the overlays read (`doktype`, `hidden`, `starttime`, `endtime`, `nav_hide`, `fe_group`, `extendToSubpages`, `is_siteroot`, `module`, `content_from_pid`, `nav_icon`…). `SubtreeSelector::tree()` will read the full page row (`*`), as the Info module does, instead of a field list, so the overlays follow the core's rules in each version. For a translation the translated row is used, so its own hidden flag shows.

**Rows of three kinds.** The list computes rows in tree order with a kind:
- `page`: a listed page, with states; counted; part of the actions;
- `structure`: a never-published page type, or a page without a translation in the chosen language, kept only where listed pages lie below it;
- `context`: with a filter, an ancestor of a matching page that does not match itself.
Only `page` rows that match the filter are counted in "listed" and sent by "Publish the listed pages"; `context` and `structure` rows are shown dimmed. Counts are computed, as now, from all `page` rows before the filter.

**Pruning.** Structure and context rows are kept only on the path from the selected page to a shown `page` row. A folder with nothing listed below it does not appear.

**Limit instead of paging.** At most 1,000 rows (all kinds) are rendered, cut in tree order; the cut is noted. 1,000 keeps the page fast to render (the whole tree of a 2,200-page site reads in about 0.2 s; the HTML of 1,000 rows with icons is estimated at well under 1 MB; task 4.1 measures it). The limit is a constant, not a setting. "Publish the listed pages" and its count are computed on the server from the filter, as now, so the limit does not change what is sent. The `rowsPage` parameter is dropped; an old link with it shows the tree from the top.

**Per-page actions through the existing page action route.** The buttons call the same AJAX route as the context menu's "Publish to …" and "Remove from …" for the page alone (`PageActionController`). That route publishes or removes at once and records the outcome in the publication records and the log, as for any single page. Alternative: a queued job of one page, which would show in the toolbar but wait for the next scheduler run (up to its interval). Chosen: the immediate route, because it is what editors already get for one page elsewhere, and it gives the result at once. Listed for review.

**Unpublish and subpages.** The target refuses to remove a page whose subpages are still on it (`manual-publishing`, "Page with published subpages"); removal does not cascade. The confirmation for "Unpublish" says so when the page has published subpages on that target (known from the publication records, without asking the target) and points to "Remove with subpages". Removing a default-language page also removes its translations from the target (`translations` spec); the confirmation says that too. The existing single-page removal has no confirmation; the module adds one (TYPO3's `Modal.confirm`).

**After an action.** The page action route answers with the outcome; the module shows it as a notification (as `page-action.js` does) and reloads itself. The filter, depth and language are kept in the module data, so a reload shows the same view; the scroll position is kept by storing `scrollY` in `sessionStorage` before the reload and restoring it after.

**Selected page always first.** The selected page is the root of the tree table, as in the Info module; it is a `page`, `structure` or `context` row like the others.

## Risks / Trade-offs

- [Full page rows for up to all pages of a subtree are heavier than the current field list] → Read only as far as the depth, as now; the 1,000-row limit caps rendering, not reading. Reading 2,200 full rows stays well under a second in the CMS copy; this is measured in the tasks.
- [The `treeline-*` classes are core CSS, not an API, and could change in a later TYPO3 version] → Used by EXT:info in 13 and 14; a functional test asserts the markup, and a visual change would only affect looks, not function.
- [Editors used to paging lose "next rows"] → The note says how to narrow the tree; the depth choice and the page tree serve the same purpose.
- [A filtered tree with many context rows can look busy] → Context rows are dimmed and only on the paths to matches.

## Migration Plan

No data or schema change. Stored module data with a `rowsPage` value is ignored. Rollback is a revert of the code.
