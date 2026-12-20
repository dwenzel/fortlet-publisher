## ADDED Requirements

### Requirement: Objects from the same record
The extension SHALL provide the converter `object`, which builds an object from the properties given in its option `data`, mapped from the same record. Such properties MAY again use `object`. An `object` property SHALL name no field.

#### Scenario: Object from fields of the same record
- **GIVEN** the page property "pageTitle" is mapped as `object` with data `headlineH1` as `object` with data `headline: title`
- **WHEN** the page "About us" is published
- **THEN** its data contains `pageTitle: {headlineH1: {headline: "About us"}}`

### Requirement: Values from a table
The extension SHALL provide the converter `map`, which returns the entry of its option `values` for the field's value, otherwise its option `default`; without a matching entry and without `default`, the property SHALL be left out.

#### Scenario: Value from a table
- **GIVEN** the property "modifier" is mapped from the field `imageorient` as `map` with values `0: above`, `25: right` and default `above`
- **WHEN** elements with the values 25 and 17 are published
- **THEN** the first has `modifier: "right"` and the second `modifier: "above"`

#### Scenario: Value not in the table without default
- **GIVEN** the property "variant" is mapped as `map` with values `1: wide` and no default
- **WHEN** an element with the value 2 is published
- **THEN** its data has no property "variant"

### Requirement: Presence of a value
The extension SHALL provide the converter `present`, which is `true` when the field holds a value other than an empty or blank text or `0`, and `false` otherwise.

#### Scenario: Presence of a value
- **GIVEN** the property "contentText" is mapped from `bodytext` as `present`
- **WHEN** an element with text and an element with an empty text are published
- **THEN** the first has `contentText: true` and the second `contentText: false`

### Requirement: Properties without a field
A property SHALL name no field when its converter reads none, and SHALL name one otherwise. Problems with fields and converter options SHALL be reported by the file check with the location of the property.

#### Scenario: Missing options and fields
- **WHEN** the mapping file maps a property as `map` without `values`, as `object` without `data`, as `object` with a `field`, or as `text` without a `field`
- **THEN** the file is reported as invalid, with the location of each property
