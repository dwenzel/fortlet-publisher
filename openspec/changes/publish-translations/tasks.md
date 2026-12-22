## 1. Languages of a target

- [ ] 1.1 `TargetLanguages`: `fortletLanguages` (`perTarget` default, `all`) and the target key `languages`; the default language always included
- [ ] 1.2 Validation in `TargetRegistry` and the target and mapping checks: unknown ids, `languages` with `all`, invalid values; unit tests
- [ ] 1.3 Shared documents per language only for the target's languages; functional test

## 2. Translations as pages

- [ ] 2.1 `StructurePageMapper`: accept a translation uid; check the translation, its default page and the target's languages; source with language; functional tests (hidden default page, language not published)
- [ ] 2.2 Start page of a language: slug from the language base, locale, parent root page, navigation section and hidden; refusal for a base without path segment and for a missing root translation
- [ ] 2.3 `PageChain` for a language: nearest ancestor with a publishable translation, else the start page; slug from the translation's URL path; parents not on the target are sent first in the same batch
- [ ] 2.4 Measure the slug collisions of the rule on a sample site; note them for the README

## 3. Content, items and links in the language

- [ ] 3.1 `ContentTreeBuilder` in a language with TYPO3's overlays for `strict`, `fallback` and `free`; containers with connected and free children; functional tests per fallback type
- [ ] 3.2 Records mapped in their language (labels, file references of the translation, element ids from the translation's uid)
- [ ] 3.3 `LanguageChain` shared by `ids` (`translated: true`), items and links; move the logic out of `RelatedIdsConverter`
- [ ] 3.4 Independent items per language: slot relations pick the record's version, translated records are their own items; functional test with a translated and an untranslated contact
- [ ] 3.5 `LinkResolver` and `MenuEntries` in the record's language; `strict` gives no address for untranslated pages; tests

## 4. Changed places

- [ ] 4.1 DataHandler hook: parents of published translations below a changed translation before and after the change; queue those that differ; functional tests (ancestor translated later, ancestor hidden, default page hidden)
- [ ] 4.2 Scheduled run: the same check after publishing or removing translations at their times

## 5. Backend, queue and status

- [ ] 5.1 Buttons for translations in the edit form and the language views of the page and list modules; entries only for targets of the language
- [ ] 5.2 "with translations" entries on default pages and in the context menu; one batch per target
- [ ] 5.3 Queue with subpages per language (`SubtreeSelector`); removal of a default page removes its translations
- [ ] 5.4 `DueSelector` and `PageStateResolver` for translations: start and end times of translation and default page; edited after changes to the translation, its content or its default page

## 6. Documentation and checks

- [ ] 6.1 README: configuring languages, the place of translations, content and fallbacks, slug collisions
- [ ] 6.2 Run unit and functional tests, PHPStan and `openspec validate --all --strict`
