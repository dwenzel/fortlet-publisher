# Proposal

## Why

The publisher sends only the default language: page translations, translated content and translated records never reach a target, so a multilingual site can be published in one language only. The target already accepts pages with their own locale below its root, shared documents per locale and selections that keep to the page's locale, so the missing part is in the publisher.

## What Changes

- **Languages per target**: a site chooses whether every language is published to every target (`fortletLanguages: all`) or each target lists its languages (`fortletLanguages: perTarget`, the default, with `languages: [1, 2]` on a target entry). The default language is always published. Without configuration nothing changes.
- **Publishable translations**: a page translation of a published language is publishable when it and its default-language page are publishable; it follows the default page's type, hidden flag, time window and the pages above it, as TYPO3 does. Hiding or removing the default page removes its translations.
- **Start page of a language**: the translation of the site's root page is published as a page below the target's root, with the last segment of the language's base as slug (for example `en`), the language's locale, and as a hidden section of the navigation, so that the language's menus and breadcrumb begin there.
- **Place of a translation**: below the nearest page above it (folders and spacers skipped) that has a publishable translation in the same language, else below the language's start page. The slug is the last segment of the translation's own URL path. The place depends on the CMS only, not on what the target already holds.
- **Places that change**: when a page translation becomes publishable or stops being publishable, the published translations below it whose place changes are queued and published again with their new parent.
- **Content of a translation**: the page's content elements, containers and their children in the page's language, chosen and ordered by the fallback type of the site language as TYPO3 does (`strict`: translated elements in the default order, untranslated ones left out, elements of the language alone added; `fallback`: untranslated elements in the fallback language; `free`: only the language's own elements). The data is mapped from the records in that language, with interface labels in that language.
- **Items in a language**: independent items (for example contacts) are published per language: a translated record is its own item with its own id; a page in a language refers to the record's version in that language, following the site language's fallbacks.
- **Links in a translation**: links to pages give the path of the page's version in that language; a page without such a version gives no link in a `strict` language and the version of the fallback language otherwise. Menu lists of a page in a language list the versions of their pages in that language, with the same rule.
- **Backend**: the Publish and Unpublish buttons appear for a translation in the language views of the page and list modules and in its edit form; the buttons of a default-language page get "with translations" entries. Publishing with subpages works per language. The queue, scheduled runs (start and end times, records that are gone) and the status cover translations.
- **Shared documents per language** are published only for the languages of the target.
- Not part of this change: a language switch between the versions of a page, and URL paths of the default language that differ from TYPO3 (moved pages with stale slugs).

## Capabilities

### New Capabilities
- `translations`: which languages are published, when a translation is publishable, its place in the page tree of the target, its content, items and links, the follow-up when places change, and how editors publish translations.

### Modified Capabilities
- `page-mapping`: "Publishable pages" admits translations of the target's languages; "Metadata and locale" adds the locale of a language's start page.
- `publishing-targets`: new requirement for the languages of a target and the site's choice between all languages and languages per target.
- `manual-publishing`: "Views without publishing buttons" no longer excludes page translations.
- `shared-documents`: "Publishing per language or globally" publishes per-language documents only for the target's languages.

## Impact

- Code: `StructurePageMapper`, `PageChain` (place of a translation), `ContentTreeBuilder` (language overlays and containers), `PageMapper`, `LinkResolver` and the menu lists (`MenuEntries`), `ReferencedItems` and the records mapping (items per language), `PublishButtons` and the context menu, `SubtreeSelector`, `DueSelector`, `PageStateResolver`, `SharedPublisher`, `TargetRegistry` and the site configuration check.
- Configuration: site key `fortletLanguages`, target key `languages`; both validated by `fortlet:mapping:check` and the target check.
- Targets: no change to the contract; the target must accept the locales of the published languages.
- Data: no schema change; publication records already hold the language of their source.
