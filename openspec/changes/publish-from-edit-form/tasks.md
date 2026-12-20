# Tasks

## 1. Shared state

- [ ] 1.1 Move the per-target state rules of `PageTreeStatus` into `PublicationStateResolver` (records and modification time to not published / published / edited / failed) and use it in the page tree; verify the page tree tests still pass and add unit or functional tests for the resolver

## 2. Header bar buttons

- [ ] 2.1 Add the `ModifyButtonBarEvent` listener for the edit form of a single default-language page: Publish drop-down with one entry per permitted usable target and its state, Unpublish drop-down with the targets the page is published on; no buttons for several records, translations, new records, other tables, sites without targets or editors without permission; verify with functional tests for every scenario in the delta spec of `manual-publishing`
- [ ] 2.2 Move the request and notification code of the context menu module into a shared module, add `edit-form-actions.js` (event delegation, unsaved-change check, request, notification, tree refresh, form reload) and load it from the listener; verify manually in TYPO3 13.4

## 3. Documentation and integration

- [ ] 3.1 Document the buttons in the README
- [ ] 3.2 In the local TYPO3 13.4 installation against the Fortlet test server: publish and unpublish a page from its edit form, see the states change in the drop-downs and the tree, try it with unsaved changes; verify in the browser
- [ ] 3.3 Run `openspec validate publish-from-edit-form --strict`, PHPStan, unit and functional tests, and confirm all CI jobs pass
