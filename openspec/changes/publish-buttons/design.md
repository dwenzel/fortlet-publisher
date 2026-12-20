# Design

## Context

Publishing from the page tree is in place: the backend route `fortlet_publisher_page` (publish/remove one page on one target, with all checks and the JSON answer), `PageMapper::isPublishable`, `PublishPermission`, the publication records, and `PageTreeStatus`, which derives the per-target state from records and the page's `tstamp`. TYPO3 13.4 and 14 both dispatch `ModifyButtonBarEvent` for the header bar of every module and of the edit form, and provide `DropDownButton` and `DropDownItem` (with label, icon and attributes). In 13.4 the event has no request; in 14 it has `getRequest()`. FormEngine exposes `hasChange()`. The list module's identifier is `web_list` in 13.4 and `records` in 14 (with `web_list` as alias).

## Goals / Non-Goals

**Goals:**
- Two buttons, Publish and Unpublish, each with one entry per target, in the edit form of a page, the page module and the list module.
- The same server route, checks and messages as the page tree; no second code path for publishing.
- The same state rules as in the page tree.

**Non-Goals:**
- Publishing from the forms of content elements or other records, or from other modules.
- Publishing several pages at once, or saving and publishing in one step.

## Decisions

### Where the buttons come from
`AddPublishButtons` listens to `ModifyButtonBarEvent` and resolves the page from the request (`getRequest()` where available, otherwise `$GLOBALS['TYPO3_REQUEST']`):
- Route `record_edit`: the `edit` parameter names exactly one record, of table `pages`, with a positive uid.
- Page module (`web_layout`) and list module (`web_list`, `records`): the request attribute `module` has one of these identifiers (or aliases), and the `id` parameter is a positive page uid.
The page row must be in the default language and live. The listener adds two `DropDownButton`s to the left side in a group of their own. Entries carry `data-fortlet-action`, `data-fortlet-target` and `data-fortlet-page`, and no `href`.
*Alternative:* a custom FormEngine element in the page properties. Rejected: the user asked for the header bar, and a field would only be visible on one tab and not in the modules.

### Shared state per target
The state rules of `PageTreeStatus` move to a small `PublicationStateResolver` (records + modification time → state per target: not published, published, edited, failed). The page tree and the buttons both use it, so they cannot disagree. Labels for the states are shared too.

### Client side
`publish-buttons.js` is loaded by the listener through the page renderer and handles clicks on elements with `data-fortlet-action` by event delegation. If FormEngine is present and `hasChange()` is true, it shows a warning notification and stops. Otherwise it posts to the existing route, shows the notification as the context menu module does, refreshes the page tree and reloads the view, so the buttons show the new state. The reload is safe because there are no unsaved changes at that point. The request and notification code shared with the context menu module moves into a small module both import.
*Alternative:* update the drop-down labels in place from the answer. Rejected: the answer does not carry the state of all targets, and a reload keeps one source of truth.

### Visibility rules
- Publish: page publishable (`PageMapper::isPublishable`) and at least one permitted usable target.
- Unpublish: at least one permitted usable target on which the page has a record with a successful publication.
- Neither for translations, workspace versions, new records, forms with several records, other tables or other modules.

## Risks / Trade-offs

- [`$GLOBALS['TYPO3_REQUEST']` in 13.4] → It is set for backend requests; if it is missing the listener does nothing, so the views still work.
- [The page renderer must still accept the module when the button bar is built] → Verified in the manual check on 13.4; if it fails there, the module is loaded through an earlier hook of each view.
- [Module identifiers change again] → The identifiers are listed in one place; the alias `web_list` keeps working in 14.
- [Reloading after an action] → Only after the check for unsaved changes, so no input is lost.

## Migration Plan

No database or configuration changes. The buttons appear after a cache flush.
