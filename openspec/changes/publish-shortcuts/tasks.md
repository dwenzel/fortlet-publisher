# Tasks

## 1. Prerequisite

- [ ] 1.1 Check the released server change `redirect-pages` and note in design.md the exact form of a redirect page in the contract (property names, how the target page is named, status) and the first Fortlet version with it; adjust the following tasks if the form differs from the design's assumption

## 2. Shortcut targets

- [ ] 2.1 Extract `ShortcutTarget` from `MenuEntries::shortcutTarget()` with modes selected, first subpage, random subpage (as first subpage) and parent, the step limit, and reasons for no target, a loop and another site; unit or functional tests for each mode, a chain, a loop and another site
- [ ] 2.2 Let `MenuEntries` use `ShortcutTarget`; existing menu list tests still pass, plus a test for a shortcut in the mode random subpage

## 3. Mapping

- [ ] 3.1 Remove shortcuts from `PageChain::NOT_PUBLISHED_TYPES`; pages below a visible shortcut are publishable, below a hidden or ended shortcut not; update the tests for pages above a page (spec scenarios "Page below a shortcut", "Page below a hidden shortcut", "Page below a link page")
- [ ] 3.2 `StructurePageMapper`: map a shortcut, refuse it with new reasons (`shortcutWithoutTarget`, `shortcutToOtherSite`) when `ShortcutTarget` finds none; labels in English and German; tests
- [ ] 3.3 `ConfiguredPageMapper`: for a shortcut, build the redirect document (structure, navigation, redirect to the Fortlet id of the target), without type, data, slots, files or items; tests that content of the shortcut page is not sent and no usage is recorded
- [ ] 3.4 Translated shortcuts: resolve on the default shortcut, redirect to the translation in the language, refuse with `shortcutTargetNotTranslated` without one; tests
- [ ] 3.5 `fortlet:mapping:check` does not ask for a mapping entry for shortcuts; test

## 4. Publishing

- [ ] 4.1 Send redirect documents through the single, batch, queue and scheduled paths; functional tests with the client stub for a shortcut alone, a shortcut with its subpages in one job (shortcut first), and a target that refuses the document (failure recorded with the target's message)
- [ ] 4.2 Keep the Fortlet id a redirect named in the publication record (new column, `ext_tables.sql`); written on publication, cleared on removal; functional test
- [ ] 4.3 DataHandler hook for changed targets: queue published shortcuts whose resolved target differs from the recorded one after pages are created, moved, hidden, shown, deleted or re-sorted below them, or after the selected page changes; status shows them as edited until sent; functional tests for "new first subpage", "selected page hidden" and "no change, no queue"

## 5. Backend

- [ ] 5.1 Module, `SubtreeSelector`, page tree status and publish buttons treat shortcuts as pages: rows with state and actions, counted, part of subtree jobs and of the dialog for pages above that are not on the target; functional tests for the module rows and the subtree job
- [ ] 5.2 Remove the shortcut from the structure-row wording in labels and help texts

## 6. Documentation and checks

- [ ] 6.1 Documentation: which pages are published (shortcuts as redirect pages, link pages and mount points not), the modes and the random subpage, content on shortcut pages, the Fortlet version needed; README and upgrade notes
- [ ] 6.2 Run all tests, PHPStan and the coding standard; `openspec validate --all --strict`
- [ ] 6.3 In a test installation with a server that has redirect pages: publish a shortcut section with a page below it, check the redirect and the page's address, move the first subpage and see the shortcut queued and sent again
