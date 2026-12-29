# Design

## Context

- `PageChain::NOT_PUBLISHED_TYPES` holds the doktypes that are refused, among them shortcuts (4). `StructurePageMapper` refuses such pages, and `PageChain::blocking()` refuses pages below them. `SubtreeSelector` and the module read the same list to decide which rows are structure rows.
- `ConfiguredPageMapper` adds type, data, navigation and slots to the structure document from the mapping file, and collects file and record usage while it does so.
- `MenuEntries::shortcutTarget()` already resolves shortcuts for menu lists: modes selected (0), first subpage (1), parent (3), up to 20 steps, visible pages only.
- `TranslationPlaces` and its DataHandler hook queue published translations whose parent changes. They are a model for queueing shortcuts whose target changes.
- The Fortlet contract has no redirect pages yet. The server change `redirect-pages` (server repository) is expected to add a page without type and content that names a target page by id, and to answer its address with a temporary redirect to that page's current address, and with 404 while the target page is not stored. The exact property names come from that change; this change follows them.

## Goals / Non-Goals

**Goals:**
- Shortcuts can be published and removed like pages, so the pages below them reach their CMS address on a target.
- The redirect follows the page it leads to when that page moves on the target.
- One resolution of shortcut targets for redirects and menu lists.

**Non-Goals:**
- Link pages (doktype 3) as redirects to external addresses; they rarely have subpages and can follow later with the same contract.
- Mount points.
- A random target at delivery time.
- Redirects for moved or renamed pages (old addresses).

## Decisions

1. **Shortcut leaves the refused types, keeps its own path.** Remove 4 from `NOT_PUBLISHED_TYPES`. `StructurePageMapper` maps a shortcut like any page (id, parent, slug, metadata, time window, hidden), then resolves its target. `PageChain::blocking()` then no longer stops at shortcuts; a hidden or ended shortcut still blocks, as any page. Alternative considered: skip shortcuts like folders, so their subpages go below the page above. Rejected: the paths on the target would differ from TYPO3's.

2. **A shared resolver.** Extract `ShortcutTarget` (Mapping) from `MenuEntries::shortcutTarget()`: input the page row, output the uid of the page it leads to or a reason why there is none (none found, loop or too many steps, other site). `MenuEntries` uses it as well, so menus and redirects agree. Mode 2 (random subpage) is treated as mode 1; the menu lists do the same then.

3. **Redirect document without the mapping file.** `ConfiguredPageMapper::document()` checks the doktype first: for a shortcut it returns the structure document plus navigation (from the mapping file's `navigation`, so menus place the shortcut as before) and the redirect, built from the Fortlet id of the target uid (`IdGenerator`, same namespace). No type, data or slots are mapped, so no files, items or usage are collected; `items_recorded` is set as for a page without items. A shortcut thus needs no entry in `pages.types`, and `fortlet:mapping:check` does not ask for one.

4. **Translations.** For a translated shortcut the target is resolved on the default shortcut (the default page decides, as for other translated pages), then the translation of that page in the language is looked up with the existing translation lookup; without a publishable one, a new reason `shortcutTargetNotTranslated`.

5. **Sending.** The redirect document goes through the same client calls and batches as page documents. The client and the batch code need no change if the contract keeps redirect pages in the page endpoints; if the server change chooses otherwise, the client follows it. A target that does not know the property refuses with 400, which is recorded as a failure with the target's message.

6. **Changed targets.** A DataHandler hook in the style of `TranslationPlacesHook`: after a page is created, moved, hidden, shown, deleted or re-sorted, the published shortcuts that may lead to it are found: shortcuts in the mode "first subpage" (or "random subpage") whose parent is the changed page's old or new parent, and shortcuts that select the changed page. For each of them the target is resolved again and compared with the target of the last publication, which the publication record keeps (new column with the Fortlet id the redirect named). Where it differs, the shortcut is queued for each target it is on and shows as edited until it is sent, as for translations whose place changes. A change of the shortcut record itself shows it as edited like any page.

7. **Module, status and buttons.** `SubtreeSelector`, the module's row building and the publish buttons use the changed type list, so shortcuts get rows, states and actions without own code. The page tree indicator follows from the status.

## Risks / Trade-offs

- [Dependency on the server] Nothing can be sent before the target runs a Fortlet version with redirect pages. → The publisher change is merged only after the server change is released; the README names the version.
- [Content on shortcut pages is dropped] Editors sometimes keep content on a shortcut page. → It is not visible in TYPO3 either, since TYPO3 redirects; the documentation says so.
- [First subpage changes often] Sorting changes below a shortcut can queue it again. → The hook queues only when the resolved target differs from the one sent, and the document is small.
- [Shortcuts published before their target] The redirect answers 404 until the target page is published. → Same as a link to an unpublished page; the module shows both states.
