# Tasks

## 1. Mapping file

- [x] 1.1 Add the site configuration key `fortletMapping`, loading of the YAML file (`EXT:` or project-relative path) and validation of the format with the location of every problem; verify with unit tests for valid files, unknown keys, unknown converters and missing files
- [x] 1.2 Add the `Converter` interface, the tagged registry and the built-in converters `text`, `integer`, `number`, `boolean`, `date`, `lines`, `flexform` and fixed values; verify with unit tests per converter

## 2. Page and content

- [x] 2.1 Add `ConfiguredPageMapper` with page type and data from the mapping, falling back to the structure-only mapping for sites without a file, and make it the `PageMapper` alias; verify with functional tests for configured, default and unmapped page types and an invalid file
- [ ] 2.2 Build the content tree: elements per column in order, items with type, name, data and deterministic ids, left-out elements by reason; verify with functional tests for two columns, hidden, time-restricted, group-restricted and unmapped elements
- [ ] 2.3 Add nested content by parent field and column, by relation field (`records` converter and relation slots), and included elements with derived ids and cycle protection; verify with functional tests for a container element, inline child records, related records and an element that includes others
- [ ] 2.4 Add `LinkResolver` and the `richtext` and `link` converters; verify with functional tests for links to pages of the same and another site, files, external, mail and phone links, and unresolvable links

## 3. Target check and feedback

- [ ] 3.1 Add reading the target's types to `TargetClient` and the check of page type, item types and slots before sending; report missing types and slots and the left-out elements in the action's message; verify with functional tests using the fake client and in the controller tests
- [ ] 3.2 Add the console command `fortlet:mapping:check`; verify with functional tests for a valid mapping, an invalid file and a slot missing on the target

## 4. Edited state

- [ ] 4.1 Take the modification times of the page's content elements, including deleted and nested ones, into account in `PageStateResolver`; verify with functional tests for an edited and a deleted element

## 5. Documentation and integration

- [ ] 5.1 Document the mapping file, the converters, custom converters and the console command in the README, with an example that uses no installation-specific names
- [ ] 5.2 In the local TYPO3 13.4 installation against the Fortlet test server, with a mapping file and type definitions written for the test: publish a page with columns, a container element and rich text with links, and read it back; verify the result and the check with a type missing on the target
- [ ] 5.3 Run `openspec validate map-page-content --strict`, PHPStan, unit and functional tests, and confirm all CI jobs pass
