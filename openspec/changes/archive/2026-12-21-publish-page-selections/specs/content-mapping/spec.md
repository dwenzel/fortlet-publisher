## ADDED Requirements

### Requirement: Ids of related records
The extension SHALL provide the converters `ids` and `id`. `ids` SHALL return the Fortlet ids of the records related through the field, in the order of the relation; `id` SHALL return the first of them. With the option `table`, the value SHALL be read as a comma-separated list of uids of that table, as FlexForms store it. Without any record, the property SHALL be left out.

#### Scenario: Categories of a page
- **GIVEN** the page property "categories" is mapped from the field `categories` as `ids`
- **WHEN** a page with the categories 4 and 9 is published
- **THEN** its data contains "categories" with the Fortlet ids of the categories 4 and 9

#### Scenario: Uids from a FlexForm
- **GIVEN** a property mapped from a FlexForm path as `ids` with `table: sys_category`
- **WHEN** an element whose FlexForm value is "9,4" is published
- **THEN** the property holds the ids of the categories 9 and 4, in this order

#### Scenario: First record
- **GIVEN** a property mapped from a FlexForm path as `id` with `table: pages`
- **WHEN** an element whose FlexForm value is "2,5" is published
- **THEN** the property holds the id of page 2

### Requirement: Which related records give ids
Only records that would be published SHALL give ids: records that are deleted, hidden or outside their time window SHALL be left out. A translated record SHALL give the id of its record in the default language, and each id SHALL appear once.

#### Scenario: Hidden record
- **GIVEN** a page with the categories 4 and 9, of which 9 is hidden
- **WHEN** the page is published
- **THEN** "categories" holds only the id of category 4

#### Scenario: Translated category
- **GIVEN** a translated page related to the translation of category 4
- **WHEN** the page is published
- **THEN** "categories" holds the id of category 4

### Requirement: FlexForm values converted with options
The option `convert` of the converter `flexform` SHALL accept, besides a converter name, a property mapping without field, such as `{ as: map, values: {...} }`. The FlexForm value SHALL then be converted by that mapping with its own options, and its problems SHALL be reported at the location of `convert`.

#### Scenario: Value from a FlexForm converted with options
- **GIVEN** the property "variant" is mapped from the path "settings.variant" with `convert: { as: map, values: { 1: wide } }`
- **WHEN** an element with the FlexForm value "1" is published
- **THEN** its data contains "variant" with "wide"

#### Scenario: Unknown option of the inner converter
- **WHEN** a mapping file gives `convert: { as: integer, values: { 1: wide } }`
- **THEN** the mapping file is invalid, and the problem names the option at the location of `convert`

### Requirement: Types of selections are checked
The types a selection picks SHALL be checked against the target's type definitions like the other types a page uses: page types for selections of pages, item types for selections of items. Before sending, the types in the selections of the document SHALL be checked. The console check against a target SHALL check every type a selection can pick: its fixed types, the `values` of a `map` its types come from, and its fallback.

#### Scenario: Selection of a type the target does not know
- **GIVEN** a teaser list selects pages of the types `news` and `event`, and the target defines no page type `event`
- **WHEN** a page with that list is published
- **THEN** nothing is sent, and the editor is told that the target does not define the page type "event"

#### Scenario: Type a selection can pick missing on the target
- **WHEN** the console command checks a mapping whose selection takes its types from a `map` with the value "event", against a target that defines no page type "event"
- **THEN** the command reports the missing page type with the location of the selection and ends with a non-zero exit code

## MODIFIED Requirements

### Requirement: Values from a table
The extension SHALL provide the converter `map`, which returns the entry of its option `values` for the field's value, otherwise its option `default`; without a matching entry and without `default`, the property SHALL be left out. An entry or the default MAY be a list of plain values; an empty list SHALL leave the property out. With the option `list`, each comma-separated part SHALL be looked up, giving the list of the entries found.

#### Scenario: Value from a table
- **GIVEN** the property "modifier" is mapped from the field `imageorient` as `map` with values `0: above`, `25: right` and default `above`
- **WHEN** elements with the values 25 and 17 are published
- **THEN** the first has `modifier: "right"` and the second `modifier: "above"`

#### Scenario: Value not in the table without default
- **GIVEN** the property "variant" is mapped as `map` with values `1: wide` and no default
- **WHEN** an element with the value 2 is published
- **THEN** its data has no property "variant"

#### Scenario: List as entry
- **GIVEN** the property "hide" is mapped from the field `layout` as `map` with values `0: []` and `4: [email, phone]`
- **WHEN** elements with the layouts 4 and 0 are published
- **THEN** the first has `hide: ["email", "phone"]` and the second has no property "hide"

#### Scenario: List of values
- **GIVEN** the property "kinds" is mapped as `map` with `list: true` and values `300: news`, `302: event`
- **WHEN** an element with the value "302,300,999" is published
- **THEN** its data contains "kinds" with `["event", "news"]`
