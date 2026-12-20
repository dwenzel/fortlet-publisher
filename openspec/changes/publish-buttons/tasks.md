# Tasks

## 1. Shared state

- [x] 1.1 Move the per-target state rules of `PageTreeStatus` into `PublicationStateResolver` (records and modification time to not published / published / edited / failed) and use it in the page tree; verify the page tree tests still pass and add tests for the resolver

## 2. Header bar buttons

- [x] 2.1 Add the `ModifyButtonBarEvent` listener that resolves the page for the edit form (`record_edit`, exactly one `pages` record), the page module and the list module (`web_layout`, `web_list`, `records`; `id` parameter), and adds the Publish drop-down (one entry per permitted usable target with its state) and the Unpublish drop-down (targets the page is published on); no buttons for several records, translations, new records, other tables, other modules, sites without targets or editors without permission; verify with functional tests for every scenario in the delta spec of `manual-publishing`
- [ ] 2.2 Move the request and notification code of the context menu module into a shared module, add `publish-buttons.js` (event delegation, unsaved-change check when FormEngine is present, request, notification, tree refresh, reload) and load it from the listener; verify manually in TYPO3 13.4

## 3. Documentation and integration

- [ ] 3.1 Document the buttons in the README
- [ ] 3.2 In the local TYPO3 13.4 installation against the Fortlet test server: publish and unpublish a page from its edit form, the page module and the list module, see the states change in the drop-downs and the tree, try the edit form with unsaved changes; verify in the browser
- [ ] 3.3 Run `openspec validate publish-buttons --strict`, PHPStan, unit and functional tests, and confirm all CI jobs pass
