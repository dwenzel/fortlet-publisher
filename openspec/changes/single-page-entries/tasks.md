# Tasks

## 1. Mapping file

- [ ] 1.1 `MappingParser`: section `pages.single` with `setting` or `page` and the keys of a page entry; problems for both, neither, and values of the wrong form; unit tests
- [ ] 1.2 `MappingConfiguration`: single entries with their selector; lookup of the entry for a page uid and site

## 2. Choice of the entry

- [ ] 2.1 `ConfiguredPageMapper`: the entry of a single page for the page and its translations, before the entry by page type and the default
- [ ] 2.2 Functional tests for "Page named by a site setting", "Translation of the named page", "Other pages of the same page type" and "Setting not set"

## 3. Checks

- [ ] 3.1 `TypeCheck::mappingProblems()`: page types, slots and items of single entries, with their location
- [ ] 3.2 `fortlet:mapping:check`: report entries that name no page of the site, and a second entry for the same page, without failing for them; functional tests

## 4. Documentation and checks

- [ ] 4.1 `Documentation/Mapping/PagesAndContent.rst`: section `pages.single` with an example for a search page
- [ ] 4.2 `CHANGELOG.md` under Unreleased
- [ ] 4.3 `composer test:unit`, `composer test:functional`, `composer phpstan`, and `openspec validate --all --strict` pass
