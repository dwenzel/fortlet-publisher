# Tasks

## 1. Converters

- [x] 1.1 Add the marker `ReadsNoField` and let `MappingParser` require or refuse `field` by it; `DataMapper` passes no value to such converters; verify with parser unit tests for both cases
- [x] 1.2 Add `object` (option `data`, nested), `map` (options `values`, `default`) and `present`, with validation of their options; verify with unit tests per converter and parser tests for missing options with their locations
- [x] 1.3 Verify with a functional test of the page mapper: a nested object from the page's title, a mapped value and a presence flag of a content element

## 2. Documentation and checks

- [ ] 2.1 Add the three converters and properties without a field to the README's converter table, with a short example
- [ ] 2.2 Run `openspec validate template-data-converters --strict`, PHPStan, unit and functional tests, and confirm all CI jobs pass
