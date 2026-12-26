## Why

A Fortlet server can group a page with its translations: a page may name the page it translates in `translationOf`, and template sets can declare language menus that list the pages of such a group, so that visitors can switch to the same page in another language. The publisher already publishes page translations, each with an id of its own and placed in the branch of its language, but it does not say which page a translation translates. The target therefore cannot build a translation group, and a language menu on a published site stays empty.

## What Changes

- A published page translation carries `translationOf`: the Fortlet id of its default-language page, derived as for every page (namespace of the site and `pages:<uid>` of the default page).
- The start page of a language, the translation of the site's root page, names the root page.
- Pages in the default language carry no `translationOf`.
- Translations that are already on a target get the property the next time they are published. Their state does not change by itself, so the documentation says how to publish them again.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `translations`: a translation names the page it translates.

## Impact

- `StructurePageMapper::translation()`: adds `translationOf` to the document. The default page's uid is already known there.
- Functional tests for translations: the document of a translation and of the start page of a language; default pages without the property.
- Documentation for editors (translations) and administrators (a note that translations already published need to be published again to appear in language menus); `CHANGELOG.md`.
- Contract: the property is defined by the target's page contract. Targets whose server predates it do not check top-level page properties they do not know and store the page as before.
- No database change and no change to ids.
