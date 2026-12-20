## 1. Configuration

- [ ] 1.1 Parse `pages.navigation.menus` (names, `as`, options validated by the source) and keep it in the mapping configuration; verify with unit tests for a valid section, an empty name and an unknown source
- [ ] 1.2 Add the interface and registry of menu list sources (autoconfigured, like converters); verify with a unit test of the registry
- [ ] 1.3 Add the converter `siteSetting` (option `setting`, dotted path, root page only); verify with functional tests for the root page, another page and a missing setting

## 2. Entries and sources

- [ ] 2.1 Compute entries from pages: visibility as in TYPO3's menus, shortcuts to their target with the shortcut's title, link pages to links or page references, folders and spacers left out; verify with functional tests over a fixture folder with a standard page, a page kept out of menus, a hidden page, a page outside its period, a shortcut in each mode and link pages to an address and to a page
- [ ] 2.2 Add the source `folder` (property `folder`, option `whenEmpty`); verify with functional tests for a folder with entries, no folder value, an empty folder with `empty` and with `inherit`
- [ ] 2.3 Add the source `pages` (option `entries` with `page` and `values`, reserved names rejected); verify with unit tests of the validation and functional tests with both pages visible and one hidden
- [ ] 2.4 Put the lists into the page's navigation and check them before sending; verify with functional tests of the page document (root with lists, page without, a source of the test extension returning an invalid entry)

## 3. Checks, documentation and integration

- [ ] 3.1 Check the `menus` configuration in `fortlet:mapping:check` and compute the lists of the root page there; describe lists, sources, `siteSetting` and republishing the carrying page in the README; verify with a functional test of the command
- [ ] 3.2 In the local TYPO3 13.4 installation against the Fortlet test server with composed menus: configure a footer list from a folder and an accessibility list, publish the root page and check the rendered menus
- [ ] 3.3 Run `openspec validate composed-menus --strict`, PHPStan, unit and functional tests, and confirm all CI jobs pass
