## Context

The publisher maps and sends only live default-language records: `StructurePageMapper` refuses translations, `ContentTreeBuilder` reads elements of the languages 0 and -1, and the buttons, the queue (`SubtreeSelector`), the scheduled run (`DueSelector`), the status (`PageStateResolver`) and the menu lists (`MenuEntries`) all select default-language pages. Some parts are ready:
- ids are derived from a translation's own uid (`fortlet-ids`);
- publication records store the source language (`source_language`, `RecordReference::$language`);
- the converters `label` and `ids` with `translated: true` already work in the record's language and follow the site language's fallbacks;
- shared documents are published per locale.

On the target, a page below the root may carry its own locale. Its descendants inherit it, menus can start at a section, and selections keep to the page's locale. The contract needs no change.

The decisions below were taken with the user:
- languages are configured per target, with a site-wide choice of all languages;
- TYPO3's rules apply for the default page, the content, the links and the fallbacks;
- the place of a translation depends on the CMS, not on the target;
- changed places are queued;
- translated records are items of their own;
- the buttons work per language and offer "with translations".

## Goals / Non-Goals

**Goals:**
- A site can publish its translations to chosen targets, each translation as a page in its language's branch of the target's tree.
- Content, items, links and menus of a translation are what TYPO3 shows in that language.
- The places of translations stay correct when translations above them come and go.

**Non-Goals:**
- A language switch linking the versions of a page.
- Default-language URL paths that differ from TYPO3 (moved pages with stale slugs).
- Languages on their own domain (no path segment in the base).
- Workspaces for translations beyond what applies to default pages.

## Decisions

### Which languages a target publishes
- A service `TargetLanguages` answers two questions: the languages of a target, and whether a target publishes a given language.
- It reads `fortletLanguages` from the site (`perTarget` or `all`) and `languages` from the target entry.
- The default language is always included.
- `TargetRegistry` validates both keys, and the problems appear in the target and mapping checks.
- Language ids are used, as the site configuration uses them; locales could change with the server's format.
- Alternative: a single target key with the value `all`. Rejected, because the user wanted the choice per site, with opt-in per target as the default.

### Translations enter the mapper by their own uid
- `PageMapper::map()` takes the uid of a page record, which may be a translation. The source becomes `RecordReference('pages', $uid, $language)`.
- The structure mapper checks three things:
  - the translation itself: hidden, deleted, live, time window;
  - the default page, with the existing checks of the page and the pages above it;
  - the target's languages.
- This keeps one entry point for buttons, queue and scheduled runs, which already pass page uids.

### Place in the tree
`PageChain` gets a language-aware variant:
- It walks the default page's rootline upwards, skipping folders and spacers, as now.
- For each page it looks up the live translation in the language, using `RelationResolver::translation()`.
- The first ancestor whose translation is publishable is the parent; with none, the language's start page is.
- The start page is the root page's translation:
  - its slug is the last path segment of the language base;
  - its parent is the root page;
  - its locale comes from `LocaleFormat`;
  - its navigation is `section: true, hidden: true`.
- Paths for links and menus come from the same walk, so a link and the published page agree.
- A parent translation that is not on the target is not sent along: the target refuses the page, as it does for default-language pages, and the editor publishes the parent first or uses "with subpages".
- Using the parent as the target holds it was rejected: the result would depend on the publishing order.

### Content in the language
- `ContentTreeBuilder` gets the language. For a language other than the default, it uses TYPO3's `LanguageAspect` built from the site language (`LanguageAspectFactory::createFromSiteLanguage`) and `PageRepository::getLanguageOverlay()`.
- How that maps to the fallback types:
  - `strict`: overlays on, plus floating elements;
  - `fallback`: mixed;
  - `free`: off, with the language's own records.
- Containers: connected children point to the default container through `tx_container_parent` (958 of 1027 English children in a sample site). So children are collected by the default container uid and overlaid in the same way. Free-mode children point to the translated container.
- Overlaid records keep the translation's uid for ids and file references, as `_LOCALIZED_UID`, and are mapped in the translation's language.
- Re-implementing the overlay rules was rejected: TYPO3's own rules are the reference the editors see.

### Items and links in the language
- The fallback logic of `RelatedIdsConverter::languages()` moves to a shared `LanguageChain`: the languages to try for a record, by the site language's fallback type.
- `ReferencedItems` and the slot relations of independent items use it to pick the related record's version. The item's source carries its language.
- `LinkResolver` resolves a page link in the record's language:
  - a page with a publishable translation gives that translation's path;
  - otherwise the fallback chain applies;
  - `strict` gives null.
- `MenuEntries` gets the same language parameter.

### Changed places
- A DataHandler hook records, before the change, the parents of the published translations below a page translation that is created, changed in visibility or time, moved or deleted. It also does so for a default page whose change affects its translations.
- After the change it computes the parents again and queues those whose parent differs, as publish jobs to each target where they are published.
- The scheduled run applies the same check after it publishes or removes translations at their times, and adds the affected pages to its batch.
- Rejected:
  - storing the published parent in the publication record, which needs a schema change and is redundant with the target;
  - republishing all translations below the changed page, which costs requests for nothing.

### Backend
- `PublishButtons` reads the language from the page module or list module, or from the edited record, and acts on the translation's uid.
- A default page gets one more entry per target, "with translations". It publishes or removes the page and its translations in the target's languages in one batch.
- The context menu in the page tree stays on default pages and gains the same entry.
- The page tree indicator keeps showing the default page's state, since the tree shows default pages. The states of translations are shown in their language views and button entries.

### Shared documents
`SharedPublisher` publishes per-language documents for the languages of the target, using `TargetLanguages`.

## Risks / Trade-offs

- **Slug collisions**: translations lifted below the start page or another ancestor can meet a sibling with the same slug. The target refuses the second one, and the publisher reports the target's message. Measuring the collisions in a large site is a task, so that the README can tell editors what to do.
- **Overlay complexity**: containers mixing connected and free children. Mitigation: functional tests for each fallback type with containers, and a comparison with TYPO3's rendering on a sample site.
- **Cost of the place check on save**: each translation change computes the places of the published translations below it. Mitigation: the check is limited to the page's subtree and to published translations, read from the publication table.
- **Configuration on the server**: a target that does not accept a locale refuses the start page. The publisher reports the target's message, and the target check names the locale.

## Migration Plan

None. Without `fortletLanguages` and `languages`, targets publish the default language as before. Existing publication records keep `source_language = 0`.

## Open Questions

None at proposal time. Measured during implementation (task 2.4) on a site with 643 translations in one language: 426 are publishable, and none of their paths collide. The README still names the case.
