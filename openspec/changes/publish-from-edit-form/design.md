# Design

## Context

Publishing from the page tree is in place: the backend route `fortlet_publisher_page` (publish/remove one page on one target, with all checks and the JSON answer), `PageMapper::isPublishable`, `PublishPermission`, the publication records, and `PageTreeStatus`, which derives the per-target state from records and the page's `tstamp`. TYPO3 13.4 and 14 both dispatch `ModifyButtonBarEvent` for every module's header bar and provide `DropDownButton` and `DropDownItem` (with label, icon and attributes). In 13.4 the event has no request; in 14 it has `getRequest()`. FormEngine exposes `hasChange()`.

## Goals / Non-Goals

**Goals:**
- Two buttons in the edit form's header bar, Publish and Unpublish, each with one entry per target.
- The same server route, checks and messages as the page tree; no second code path for publishing.
- The same state rules as in the page tree.

**Non-Goals:**
- Publishing from the forms of content elements or other records.
- Publishing several pages at once, or saving and publishing in one step.

## Decisions

### Where the buttons come from
`AddEditFormButtons` listens to `ModifyButtonBarEvent`. It acts only for the route `record_edit` (from `getRequest()` where available, otherwise `$GLOBALS['TYPO3_REQUEST']`) when the `edit` parameter names exactly one record, of table `pages`, with a positive uid, and that record is in the default language. It adds two `DropDownButton`s to the left side in a group of their own, after the save buttons. Entries carry `data-fortlet-action`, `data-fortlet-target` and `data-fortlet-page`, and no `href`.
*Alternative:* a custom FormEngine element in the page properties. Rejected: the user asked for the header bar, and a field would only be visible on one tab.

### Shared state per target
The state rules of `PageTreeStatus` move to a small `PublicationStateResolver` (records + modification time → state per target: not published, published, edited, failed). The page tree and the edit form both use it, so the two places cannot disagree. Labels for the states are shared too.

### Client side
`edit-form-actions.js` is loaded by the listener through the page renderer and handles clicks on elements with `data-fortlet-action` by event delegation. Before sending it checks `FormEngine.hasChange()`; with unsaved changes it shows a warning notification and stops. Otherwise it posts to the existing route, shows the notification as the context menu module does, refreshes the page tree and reloads the edit form, so the buttons show the new state. The reload is safe because the form has no unsaved changes at that point. The request and notification code shared with the context menu module moves into a small module both import.
*Alternative:* update the drop-down labels in place from the answer. Rejected: the answer does not carry the state of all targets, and a reload keeps one source of truth.

### Visibility rules
- Publish: page publishable (`PageMapper::isPublishable`) and at least one permitted usable target.
- Unpublish: at least one permitted usable target on which the page has a record with a successful publication.
- Neither for translations, workspace versions, new records (uid not positive) or forms with several records.

## Risks / Trade-offs

- [`$GLOBALS['TYPO3_REQUEST']` in 13.4] → It is set for backend requests; if it is missing the listener does nothing, so the form still works.
- [The page renderer must still accept the module when the button bar is built] → Verified in the manual check on 13.4; if it fails there, the module is loaded through a second, earlier listener (`AfterFormEnginePageInitializedEvent`).
- [Reloading the form after an action] → Only after the check for unsaved changes, so no input is lost.

## Migration Plan

No database or configuration changes. The buttons appear after a cache flush.
