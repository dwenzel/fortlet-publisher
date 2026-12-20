# Proposal

## Why

Editors publish pages from the page tree, but most of their work happens in the edit form of a page, the page module and the list module. They should be able to publish the page they are working on from there, to the target they choose, and see whether the page is published on each target.

## What Changes

- The header bar of three backend views gets a "Publish" button: the edit form of a page, the page module and the list module. In the edit form it acts on the edited page; in the two modules on the page selected in the page tree. Its drop-down lists every usable target the editor may publish to, each with the page's state there (not published, published, edited since publication, last attempt failed). Choosing a target publishes the page there.
- A separate "Unpublish" button with its own drop-down lists the targets on which the page is recorded as published; choosing one removes the page there.
- Publishing and unpublishing use the existing backend route, checks and notifications. In the edit form, a form with unsaved changes is not published: the editor is asked to save first.
- After an action the view and the page tree show the new state.
- The buttons appear only for exactly one stored page in the default language. Pages that are not publishable get no Publish button; the Unpublish button still appears if the page is recorded as published somewhere.

## Capabilities

### New Capabilities

None.

### Modified Capabilities
- `manual-publishing`: adds requirements for the Publish and Unpublish buttons in the edit form of a page, the page module and the list module, their per-target states, and the handling of unsaved changes. The existing requirements for permission checks and feedback apply to the buttons unchanged.

## Impact

- New code: an event listener for header bars (`ModifyButtonBarEvent`), an ES module for the buttons, labels.
- The state per target is computed by the same rules as in the page tree; that logic is shared instead of duplicated.
- The list module is called `web_list` in TYPO3 13.4 and `records` in TYPO3 14; both are recognised.
- No change to the backend route, the database or the Fortlet API.
- Edit forms of content elements and other records, and other modules, are not part of this change.
