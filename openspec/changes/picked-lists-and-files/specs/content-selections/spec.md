## MODIFIED Requirements

### Requirement: Selections in data
The extension SHALL provide the converter `selection`, which reads no field and returns a selection in the form the Fortlet server defines. Its option `pick` SHALL be `pages` or `items`. Its options `types`, `filter`, `order`, `limit`, `offset`, `below` and `ids` SHALL describe the corresponding parts of the selection. `types` is required unless the selection has `ids`. One type SHALL be sent as a string and several as a list.

#### Scenario: Latest news pages
- **GIVEN** the property "entries" of the content type "teaserList" is mapped as `selection` with `pick: pages`, the fixed types `news`, the ordering by `sortDate` descending and the fixed limit 3
- **WHEN** a teaser list element is published
- **THEN** its data contains "entries" with `{ "pick": "pages", "type": "news", "order": [{ "property": "sortDate", "direction": "desc" }], "limit": 3 }`

#### Scenario: Several types
- **GIVEN** the types of a selection are fixed to `news` and `event`
- **WHEN** the element is published
- **THEN** the selection has `"type": ["news", "event"]`

#### Scenario: Invalid options
- **WHEN** a mapping file maps a property as `selection` without `types` and without `ids`, with a `pick` other than `pages` or `items`, or with an ordering whose direction is neither `asc` nor `desc`
- **THEN** the mapping file is invalid and the problem names the property

## ADDED Requirements

### Requirement: Picked entries
The option `ids` of `selection` SHALL be computed from the element's record like any property and SHALL send the picked pages or items as a list of ids, in the order the editor gave them. A selection with `ids` SHALL NOT have `order`, `filter` or `below`; it MAY have `types` and `limit`. An empty `ids` without fallback SHALL leave the whole property out, also when the selection has `types`. Picked entries SHALL be referenced, not copied.

#### Scenario: Teaser list of picked pages
- **GIVEN** the property "entries" is mapped as `selection` with `pick: pages` and `ids: { field: selected_pages, as: ids, translated: true }`
- **WHEN** an element that picks the pages 12, 7 and 30, in this order, is published
- **THEN** its data contains "entries" with `{ "pick": "pages", "ids": [<id of 12>, <id of 7>, <id of 30>] }`

#### Scenario: One picked page
- **GIVEN** a selection with `ids` from a relation field and the fixed limit 1
- **WHEN** an element that picks one page is published
- **THEN** the selection has the id of that page and `"limit": 1`

#### Scenario: Nothing picked
- **WHEN** an element whose relation field is empty is published
- **THEN** its data has no property for the selection

#### Scenario: Nothing picked, with a type
- **GIVEN** a selection with `ids` from a relation field and the fixed type `article`
- **WHEN** an element whose picked pages are all hidden is published
- **THEN** its data has no property for the selection, not a selection of every `article` page

#### Scenario: Ordering with picked entries
- **WHEN** a mapping file maps a selection with `ids` and `order`, `filter` or `below`
- **THEN** the mapping file is invalid and the problem names the selection and the option

#### Scenario: Picked page changed later
- **GIVEN** a list picks page 7, and the list's page is published
- **WHEN** page 7 gets a new title and is published again
- **THEN** the list shows the new title without its own page being published again

### Requirement: Types of picked entries
A selection with `ids` and `types` SHALL be checked against the target's types like any selection. A selection with `ids` and without `types` SHALL NOT be checked for types.

#### Scenario: Picked pages of any type
- **GIVEN** a selection with `ids` and without `types`
- **WHEN** the console command checks the mapping against a target
- **THEN** it reports no problem for the types of that selection
