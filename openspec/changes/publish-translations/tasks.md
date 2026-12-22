## 1. Languages of a target

- [x] 1.1 `TargetLanguages`: `fortletLanguages` (`perTarget` default, `all`) and the target key `languages`; the default language always included
- [x] 1.2 Validation in `TargetRegistry` and the target and mapping checks: unknown ids, `languages` with `all`, invalid values; unit tests
- [x] 1.3 Shared documents per language only for the target's languages; functional test

## 2. Translations as pages

- [x] 2.1 `StructurePageMapper`: accept a translation uid; check the translation, its default page and the target's languages; source with language; functional tests (hidden default page, language not published)
- [x] 2.2 Start page of a language: slug from the language base, locale, parent root page, navigation section and hidden; refusal for a base without path segment and for a missing root translation
- [x] 2.3 `PageChain` for a language: nearest ancestor with a publishable translation, else the start page; slug from the translation's URL path
- [x] 2.4 Measure the slug collisions of the rule on a sample site; note them for the README

## 3. Content, items and links in the language

- [x] 3.1 `ContentTreeBuilder` in a language with TYPO3's overlays for `strict`, `fallback` and `free`; containers with connected and free children; functional tests per fallback type
- [x] 3.2 Records mapped in their language (file references and inline records of the translation, element ids from the translation's uid; elements map no labels, those come from shared documents per language)
- [x] 3.3 `LanguageChain` shared by `ids` (`translated: true`), items and links; move the logic out of `RelatedIdsConverter`
- [x] 3.4 Independent items per language: slot relations pick the record's version, translated records are their own items; functional test with a translated and an untranslated contact
- [x] 3.5 `LinkResolver` and `MenuEntries` in the record's language; `strict` gives no address for untranslated pages; tests

## 4. Changed places

- [x] 4.1 DataHandler hook: parents of published translations below a changed translation before and after the change; queue those that differ; functional tests (ancestor translated later, ancestor hidden, default page hidden)
- [x] 4.2 Scheduled run: the same check after publishing or removing translations at their times

## 5. Backend, queue and status

- [x] 5.1 Buttons for translations in the edit form and the language views of the page and list modules; entries only for targets of the language
- [x] 5.2 "with translations" entries on default pages and in the context menu; one batch per target
- [x] 5.3 Queue with subpages per language (`SubtreeSelector`); removal of a default page removes its translations
- [x] 5.4 `DueSelector` and `PageStateResolver` for translations: start and end times of translation and default page; edited after changes to the translation, its content or its default page

## 6. Documentation and checks

- [x] 6.1 README: configuring languages, the place of translations, content and fallbacks, slug collisions
- [x] 6.2 Run unit and functional tests, PHPStan and `openspec validate --all --strict`
