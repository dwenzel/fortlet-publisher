## Why

The Publish module lists the subtree as a flat table with indentation, its own "hidden" badge and paging. It does not look like the TYPO3 backend: editors expect the page icons with their overlays (hidden, start and end time, hidden in menus, page type) and a tree like the core page tree. Paging also cuts branches apart, so a page can appear on one page of rows and its subpages on the next.

## What Changes

- Each row shows the core page icon with its overlays and the core tooltip, in place of the "hidden" badge.
- The subtree is shown as a tree table, like Web > Info > "Pagetree overview": tree lines and indentation in the title column, the state columns per target next to it. No second interactive tree; the page tree on the left still selects the start page.
- **BREAKING (layout)**: paging is removed. The depth choice limits the tree. A very large tree stops after 1,000 rows, in tree order, with a note naming how many pages there are and how to narrow it; counts and actions still cover all pages.
- Folders, shortcuts and other page types that are never published appear in the tree as dimmed structure rows without states, so the tree lines stay intact. They are not counted and not part of any action.
- With a state filter, the ancestors of matching pages appear dimmed for context. They are not counted and not part of "Publish the listed pages", which still sends exactly the matching pages.
- With a language other than the default chosen, pages without a translation appear as dimmed structure rows only where translated pages lie below them.
- "Publish the listed pages" names the total number of listed pages, so a cut tree does not suggest that only the shown rows are sent.
- New: each listed page offers "Publish" and/or "Unpublish" for the filter's target, depending on its state there, for that page alone. They act as the context menu's entries for the page alone do. "Unpublish" asks for confirmation first.
- Counts per target, the filter, the language choice and the existing actions stay as they are.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `publishing-module`: the list becomes a tree with core icons and without paging; never-published page types, ancestors of filtered pages and untranslated pages appear as dimmed rows; a row limit; actions per page.

## Impact

- `PublishList`, `ListQuery`, `ListResult`: the tree rows with structure rows and tree lines, the row limit; paging removed.
- `SubtreeSelector::tree()`: also returns the rows of never-published page types, marked, and the page fields the icon needs.
- `PublishModuleController` and the template `PublishModule/Index.html`: icons, tree lines, dimmed rows, the limit note; paging and the hidden badge removed.
- Language labels for the limit note and the structure rows; the paging labels go away.
- Documentation: the editors' page on the module.
- `publish-module.js`: the per-page buttons call the existing page action route (as `page-action.js` does), with a confirmation for "Unpublish", then reload the module at the same scroll position.
- No change to the queue, the existing dialogs, the counts, the publication records or the target contract.
