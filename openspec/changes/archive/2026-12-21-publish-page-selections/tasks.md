# Tasks

## 1. Converters for values

- [x] 1.1 `map` with the option `list`: split at commas, trim, look up each part (with `default`), drop parts without an entry, accept a value that already is a list, and leave the property out for an empty result. Verify with unit tests of `MapConverter` for each scenario of "Values from a table", and an unchanged result without `list`.
- [x] 1.2 `convert` of `flexform` as a mapping with options:
  - the parser parses it with `property()` at `<location>.convert`, without a field;
  - `ConversionContext` converts with that `PropertyMapping`;
  - a converter name keeps the current behaviour.

  Verify with unit tests of the parser (valid mapping, unknown converter, unknown option of the inner converter reported at its location) and of `FlexFormConverter` ("Value from a FlexForm converted with options").
- [x] 1.3 Converters `ids` and `id`:
  - records from a relation field through `RelationResolver`, or from a uid list with `table`;
  - records filtered by `RecordVisibility`, translations taken as their default-language record, duplicates dropped;
  - ids derived with `FortletIdGenerator` for the site of the context.

  Verify with functional tests against fixture pages and categories: "Categories of a page", "Uids from a FlexForm", "First record", "Translated category", "Hidden record", and an empty result leaving the property out.

## 2. Selections

- [x] 2.1 Parse the options of `selection`:
  - `pick` (`pages` or `items`) and `order` (property and direction) as written;
  - `types`, `limit`, `offset`, `below` and the filter values with `property()`, after taking off `otherwise`;
  - `types` required; filters with `property` and exactly one of `equals`, `in`, `from`, `to`.

  Verify with unit tests of the parser for valid options and for each case of "Invalid options", each problem with its location.
- [x] 2.2 Implement `SelectionConverter` (`ReadsNoField`):
  - convert the parts;
  - apply `otherwise`;
  - drop empty filters, `limit`, `offset` and `below`;
  - leave out the property for empty types;
  - first id for `below`;
  - one type as a string.

  Verify with unit tests for each scenario of "Selections in data", "Parts of a selection from the element" and "Empty settings do not restrict".
- [x] 2.3 Map a FlexForm teaser list end to end: a content element fixture with a FlexForm holding page types, categories, a starting point and a limit, mapped with the example of the design. Verify with a functional test of the content mapping that compares the published item data with the expected selection, ids included.

## 3. Checks

- [x] 3.1 Collect the kind and types each selection sends during mapping. Carry them in `PageDocument` and `ItemDocument`, and check them in `TypeCheck::problems()`. Verify with unit tests of `TypeCheck` ("Selection of a type the target does not know", and the item kind for `pick: items`). Add a functional test of the page publication that is refused with the message naming the type.
- [x] 3.2 In `TypeCheck::mappingProblems()`, collect the types a selection can pick: fixed values, `values` of a `map` (also inside `convert`) and `otherwise`. Verify with a unit test, and with a functional test of the console command ("Type a selection can pick missing on the target").

## 4. Documentation and checks

- [x] 4.1 Document in the README:
  - `selection`, `id`, `ids`, `list` of `map`, and `convert` with options in the converter table;
  - a section on lists of pages with the example of the design and the page mapping of an ordering property and categories;
  - the limits: one starting point with its subtree, no hand-picked order.

  Verify by reading the sections against the specs.
- [x] 4.2 Run all tests and checks: unit, functional, PHPStan, `openspec validate --strict`.
- [x] 4.3 Map a teaser list of the installation in a test site and publish it to a Fortlet test server that supports type lists. Verify that the list on the delivered page shows the expected entries, excludes the page itself, and changes after publishing a newer page of a listed type without publishing the list again.
