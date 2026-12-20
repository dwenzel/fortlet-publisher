# Proposal

## Why

Editors publish pages from the page tree, but most of their work happens in the edit form of a page. After saving, they should be able to publish the page from where they are, to the target they choose, and see there whether the page is published on each target.

## What Changes

- The header bar of the edit form of a page gets a "Publish" button with a drop-down that lists every usable target the editor may publish to, each with the page's state on that target (not published, published, edited since publication, last attempt failed). Choosing a target publishes the page there.
- A separate "Unpublish" button with its own drop-down lists the targets on which the page is recorded as published; choosing one removes the page there.
- Publishing and unpublishing use the existing backend route, checks and notifications. A form with unsaved changes is not published: the editor is asked to save first.
- After an action the edit form and the page tree show the new state.
- The buttons appear only in the edit form of exactly one page in the default language. Pages that are not publishable get no Publish button; the Unpublish button still appears if the page is recorded as published somewhere.

## Capabilities

### New Capabilities

None.

### Modified Capabilities
- `manual-publishing`: adds requirements for the Publish and Unpublish buttons in the edit form of a page, their per-target states, and the handling of unsaved changes. The existing requirements for permission checks and feedback apply to the buttons unchanged.

## Impact

- New code: an event listener for the header bar of the edit form (`ModifyButtonBarEvent`), an ES module for the buttons, labels.
- The state per target is computed by the same rules as in the page tree; that logic is shared instead of duplicated.
- No change to the backend route, the database or the Fortlet API.
- Edit forms of content elements and other records are not part of this change.
