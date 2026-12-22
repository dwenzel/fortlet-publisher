# content-selections Specification

## Purpose

Lists that the Fortlet server computes at delivery: content whose data holds a selection of pages or items, built from the settings of a TYPO3 element, so that such lists stay current without publishing the pages that show them again.

## Requirements

### Requirement: Selections in data
The extension SHALL provide the converter `selection`, which reads no field and returns a selection in the form the Fortlet server defines. Its option `pick` SHALL be `pages` or `items`. Its options `types`, `filter`, `order`, `limit`, `offset` and `below` SHALL describe the corresponding parts of the selection. `types` is required. One type SHALL be sent as a string and several as a list.

#### Scenario: Latest news pages
- **GIVEN** the property "entries" of the content type "teaserList" is mapped as `selection` with `pick: pages`, the fixed types `news`, the ordering by `sortDate` descending and the fixed limit 3
- **WHEN** a teaser list element is published
- **THEN** its data contains "entries" with `{ "pick": "pages", "type": "news", "order": [{ "property": "sortDate", "direction": "desc" }], "limit": 3 }`

#### Scenario: Several types
- **GIVEN** the types of a selection are fixed to `news` and `event`
- **WHEN** the element is published
- **THEN** the selection has `"type": ["news", "event"]`

#### Scenario: Invalid options
- **WHEN** a mapping file maps a property as `selection` without `types`, with a `pick` other than `pages` or `items`, or with an ordering whose direction is neither `asc` nor `desc`
- **THEN** the mapping file is invalid and the problem names the property

### Requirement: Parts of a selection from the element
Each of `types`, `limit`, `offset`, `below` and the value of each filter SHALL be either a fixed value or a property mapping computed from the element's record, like any data property. Each of them MAY have a fallback (`otherwise`), used when its computed value is empty. A filter SHALL name the property of the picked content and compare it by `equals`, `in`, `from` or `to`.

#### Scenario: Settings from a FlexForm
- **GIVEN** the selection takes its limit from the FlexForm path `settings.maxItems` as an integer, with the fallback 6
- **WHEN** elements with the FlexForm values "3" and "" are published
- **THEN** the first selection has the limit 3 and the second the limit 6

#### Scenario: Types from a list of page types
- **GIVEN** the selection takes its types from the FlexForm path `settings.pageTypes`, converted by `map` with `list: true` and the values `300: news`, `302: event`, with the fallback `[news, event]`
- **WHEN** elements with the FlexForm values "302" and "" are published
- **THEN** the first selection has `"type": "event"` and the second `"type": ["news", "event"]`

#### Scenario: Category filter
- **GIVEN** a filter on the property `categories` with `in` taken from the FlexForm path `settings.categories` as `ids` of the table `sys_category`
- **WHEN** an element whose FlexForm selects the categories 4 and 9 is published
- **THEN** the selection has the filter `{ "property": "categories", "in": [<id of category 4>, <id of category 9>] }`

#### Scenario: Starting point
- **GIVEN** `below` is taken from the FlexForm path `settings.startingpoint` as `id` of the table `pages`
- **WHEN** an element whose starting point is page 2 is published
- **THEN** the selection has `"below"` with the Fortlet id of page 2

### Requirement: Empty settings do not restrict
A filter whose value is empty and has no fallback SHALL be left out of the selection. `limit`, `offset` and `below` SHALL be left out when empty and without a fallback. When the types are empty and have no fallback, the whole property SHALL be left out.

#### Scenario: No categories selected
- **GIVEN** a selection with a category filter from the FlexForm
- **WHEN** an element without selected categories is published
- **THEN** the selection has no filter on `categories`

#### Scenario: No types
- **GIVEN** a selection whose types come from a field without a fallback
- **WHEN** an element whose field is empty is published
- **THEN** its data has no property for the selection

#### Scenario: Several starting points
- **GIVEN** `below` is taken as `id` from a FlexForm field
- **WHEN** an element with the starting points 2 and 5 is published
- **THEN** `below` holds the id of page 2, the first one
