# Design

## Context

- `PageChain::NOT_PUBLISHED_TYPES` holds the doktypes that are refused, among them shortcuts (4). `StructurePageMapper` refuses such pages, and `PageChain::blocking()` refuses pages below them. `SubtreeSelector` and the module read the same list to decide which rows are structure rows.
- `ConfiguredPageMapper` adds type, data, navigation and slots to the structure document from the mapping file, and collects file and record usage while it does so.
- `MenuEntries::shortcutTarget()` resolves shortcuts for menu lists (modes selected, first subpage, parent; up to 20 steps). Menu lists keep doing so; this change does not touch them.
- The server change `redirect-pages` (fe-server PR #184) adds the page property `redirect` with `page` (a Fortlet id), `firstChild: true` or `url`, and an optional `status` (default 307). A redirect page carries no `type`, `data` or `slots` (400 otherwise); navigation, locale, `translationOf` and `cache` apply. Its address answers the status with the target's current path, and 404 while the target is not stored, for loops and for chains longer than 5. Pages below it resolve as usual; tree menus and breadcrumbs list it with its own path; selections by type and the search leave it out. Checked against the merged server proposal on 2026-12-29: the form matches. First release with redirect pages: Fortlet 0.15.0.

## Goals / Non-Goals

**Goals:**
- Shortcuts can be published and removed like pages, so the pages below them reach their CMS address on a target.
- The redirect follows the page it leads to when that page moves on the target.
- The target resolves what it can (first child, current paths), so the publisher sends a shortcut again only when the shortcut itself changes.

**Non-Goals:**
- Link pages (doktype 3) as redirects to external addresses; they rarely have subpages and can follow later with the same contract.
- Mount points.
- A random target at delivery time.
- Redirects for moved or renamed pages (old addresses).

## Decisions

1. **Shortcut leaves the refused types, keeps its own path.** Remove 4 from `NOT_PUBLISHED_TYPES`. `StructurePageMapper` maps a shortcut like any page (id, parent, slug, metadata, time window, hidden), then builds its redirect. `PageChain::blocking()` then no longer stops at shortcuts; a hidden or ended shortcut still blocks, as any page. Alternative considered: skip shortcuts like folders, so their subpages go below the page above. Rejected: the paths on the target would differ from TYPO3's.

2. **Redirect by mode, resolved by the target where possible.** Selected page: `redirect.page` with the Fortlet id of the selected uid, also when that page is a shortcut (the target follows chains). First subpage and random subpage: `redirect.firstChild: true`; the target picks the first child it holds in menu order, which follows changes below the shortcut without a hook or re-queueing, and never leads to a page the target lacks. Parent page: the Fortlet id of the shortcut's parent. No `status` is sent; the default 307 is what TYPO3 answers. Alternative considered: resolve the first subpage in the publisher (as `MenuEntries` does) and re-queue shortcuts when pages below them change. Rejected: more code, and the redirect could name a page that is not on the target.

3. **Redirect document without the mapping file.** `ConfiguredPageMapper::document()` checks the doktype first: for a shortcut it returns the structure document plus navigation (from the mapping file's `navigation`, so menus place the shortcut as before) and the redirect, built from the Fortlet id of the target uid (`IdGenerator`, same namespace). No type, data or slots are mapped, so no files, items or usage are collected; `items_recorded` is set as for a page without items. A shortcut thus needs no entry in `pages.types`, and `fortlet:mapping:check` does not ask for one.

4. **Translations.** A translated shortcut uses the mode and selected page of its default page. A named page is replaced by its translation in the language (existing translation lookup); without a publishable one, a new reason `shortcutTargetNotTranslated`. `firstChild` stays as it is, since the translation's children on the target are in its language.

5. **Sending.** The redirect document goes through the same client calls and batches as page documents. The client and the batch code need no change if the contract keeps redirect pages in the page endpoints; if the server change chooses otherwise, the client follows it. A target that does not know the property refuses with 400, which is recorded as a failure with the target's message.

6. **No re-queueing.** A redirect only changes when the shortcut record changes (mode, selected page), which already shows the shortcut as edited. Moves of the selected page and changes below a first-subpage shortcut are followed by the target.

7. **Module, status and buttons.** `SubtreeSelector`, the module's row building and the publish buttons use the changed type list, so shortcuts get rows, states and actions without own code. The page tree indicator follows from the status.

## Risks / Trade-offs

- [Dependency on the server] Nothing can be sent before the target runs a Fortlet version with redirect pages. → The publisher change is merged only after the server change is released; the README names the version.
- [Content on shortcut pages is dropped] Editors sometimes keep content on a shortcut page. → It is not visible in TYPO3 either, since TYPO3 redirects; the documentation says so.
- [First child on the target differs from TYPO3's first subpage] The target picks among the children it holds, in menu order; TYPO3 picks among all visible subpages. → They agree once the subpages are published; until then the target leads to a published page instead of a missing one.
- [Shortcuts published before their target] The redirect answers 404 until the target page is published. → Same as a link to an unpublished page; the module shows both states.
