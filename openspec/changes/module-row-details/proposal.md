## Why

After the tree view went live, the editor compared it with the backend and found differences:
- The tree lines break in tall rows.
- Titles link to the edit form, and coming back from it does not work.
- Hidden pages offer a "Publish" button that cannot succeed.
- States shown as text badges are hard to scan.
- The time of publication sits inside the state cell.
- The action column has a long label that the backend's record list does not have.

## What Changes

- **State icons:** the state of a page on a target is shown as core icons, one per state, each with the state's text as its title and as visually hidden text.
- **Published column:** the time of the last publication moves into its own "Published" column after each target's state column, in the backend's date and time format. It is empty when the page is not on the target.
- **Titles:** titles are plain text. As in the backend's page tree overview, the page icon opens the context menu when the user may edit the page.
- **Deactivated "Publish":** a page that cannot be published shows the publish button deactivated, with the reason as its title and accessible label. "Unpublish" stays where the page is on the target.
- **Action column:** the buttons form a group of icon-only buttons, as in the record list. The column has no visible label, only a visually hidden one.
- **Tree lines:** rows stay one line high, as in the page tree overview, so the tree lines are not interrupted.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `publishing-module`: state per page and target shown as icons, with the time of publication in its own column; the page icon opens the context menu; a deactivated publish button with the reason; the action column's buttons.

## Impact

- `PublishModuleController`, the template, `PublishList` (the reason a page cannot be published, from the page mapper's refusal) and labels.
- On TYPO3 14, the module uses `setPageBreadcrumb()` and `checkRecordEditAccess()` in place of the APIs TYPO3 14 deprecates.
- Documentation: the editors' page.
