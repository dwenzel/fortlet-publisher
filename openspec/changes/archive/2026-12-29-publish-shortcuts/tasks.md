# Tasks

## 1. Prerequisite

- [x] 1.1 Check the merged server change `redirect-pages` (fe-server PR #184) against design.md (`redirect.page`, `redirect.firstChild`, no `status`), note the first Fortlet release with it, and adjust the following tasks if the merged form differs

## 2. Mapping

- [x] 2.1 Remove shortcuts from `PageChain::NOT_PUBLISHED_TYPES`; pages below a visible shortcut are publishable, below a hidden or ended shortcut not; update the tests for pages above a page (spec scenarios "Page below a shortcut", "Page below a hidden shortcut", "Page below a link page")
- [x] 2.2 `StructurePageMapper`: map a shortcut and build `redirect` by mode (selected page, first and random subpage as `firstChild`, parent page); refuse a selected page that does not exist or belongs to another site with new reasons (`shortcutTargetMissing`, `shortcutToOtherSite`); labels in English and German; tests per mode
- [x] 2.3 `ConfiguredPageMapper`: for a shortcut, send the structure, navigation and redirect, without type, data, slots, files or items; tests that content of the shortcut page is not sent and no usage is recorded
- [x] 2.4 Translated shortcuts: mode of the default page, a named page replaced by its translation, `firstChild` kept, refuse with `shortcutTargetNotTranslated` without a translation; tests
- [x] 2.5 `fortlet:mapping:check` does not ask for a mapping entry for shortcuts; test

## 3. Publishing

- [x] 3.1 Send redirect documents through the single, batch, queue and scheduled paths; functional tests with the client stub for a shortcut alone, a shortcut with its subpages in one job (shortcut first), and a target that refuses the document (failure recorded with the target's message)

## 4. Backend

- [x] 4.1 Module, `SubtreeSelector`, page tree status and publish buttons treat shortcuts as pages: rows with state and actions, counted, part of subtree jobs and of the dialog for pages above that are not on the target; functional tests for the module rows and the subtree job
- [x] 4.2 Remove the shortcut from the structure-row wording in labels and help texts

## 5. Documentation and checks

- [x] 5.1 Documentation: which pages are published (shortcuts as redirect pages, link pages and mount points not), the modes, the random subpage as first child, content on shortcut pages, the Fortlet version needed; README and upgrade notes
- [x] 5.2 Run all tests, PHPStan and the coding standard; `openspec validate --all --strict`
- [x] 5.3 In a test installation with a server that has redirect pages: publish a shortcut section with a page below it, check the redirect and the page's address, move the first subpage and see the redirect follow without publishing the shortcut again
