## MODIFIED Requirements

### Requirement: Converters
The value of a data property SHALL be computed by a named converter from one or more fields of the record. The extension SHALL provide converters for text, integers, numbers, booleans, dates, file sizes, lists of lines, rich text, links, values of a FlexForm field by path, related records mapped to a list of objects, and fixed values. An installation SHALL be able to register its own converters by name.

#### Scenario: Related records
- **GIVEN** the property "contacts" of the content type "contact" is mapped from a relation field to a list of objects with "name" and "email"
- **WHEN** a contact element referring to two addresses is published
- **THEN** its data contains "contacts" with two objects in the order of the relation

#### Scenario: Value from a FlexForm
- **GIVEN** the property "limit" is mapped from the path "settings.limit" of the element's FlexForm as an integer
- **WHEN** an element with the FlexForm value "5" is published
- **THEN** its data contains "limit" with the number 5

#### Scenario: Converter of the installation
- **GIVEN** the installation registers a converter "rating" and the mapping uses it for the property "stars"
- **WHEN** an element is published
- **THEN** "stars" holds the value returned by that converter

## ADDED Requirements

### Requirement: Date formatted by a pattern
The converter `date` SHALL accept the option `pattern`, an ICU date pattern. With it, the value SHALL be the date formatted by that pattern in the locale of the record's language and the installation's time zone, instead of ISO 8601. The options `time` and `fallback` SHALL apply as without a pattern. `pattern` and `format` SHALL NOT be used together.

#### Scenario: Short date in German
- **GIVEN** the property "dateShort" is mapped from `start_date` as `date` with `pattern: dd.MM.yy`
- **WHEN** a German page with the start date 2025-10-09 is published
- **THEN** its data contains `dateShort: "09.10.25"`

#### Scenario: Weekday in the record's language
- **GIVEN** the property "day" is mapped from `start_date` as `date` with `pattern: EEEE`
- **WHEN** a page with the start date 2026-10-16 is published in German and in English
- **THEN** the German page's data contains `day: "Freitag"` and the English page's `day: "Friday"`

#### Scenario: Time of day with literal text
- **GIVEN** the property "time" is mapped from `start_date` as `date` with `time: start_time` and `pattern: "HH:mm 'Uhr'"`
- **WHEN** a page with the start date 2027-03-12 and the start time 50400 is published
- **THEN** its data contains `time: "14:00 Uhr"`

#### Scenario: No date
- **WHEN** a page without a start date is published
- **THEN** its data has no property "dateShort"

#### Scenario: Pattern and format together
- **GIVEN** a property mapped as `date` with both `pattern` and `format`
- **WHEN** the mapping is checked
- **THEN** the check reports that `pattern` and `format` exclude each other

### Requirement: Date pattern per language
The option `pattern` SHALL also accept a map from language codes to patterns, with the key `*` for languages that have no own entry. A record whose language has no entry, while the map has no `*` key either, SHALL leave the property out. A map without entries or with a value that is not a text SHALL be reported by the check of the mapping.

#### Scenario: Own pattern for English
- **GIVEN** the property "time" is mapped as `date` with `pattern: { de: "HH:mm 'Uhr'", "*": "h:mm a" }`
- **WHEN** a page with the time 14:00 is published in German and in English
- **THEN** the German page's data contains `time: "14:00 Uhr"` and the English page's `time: "2:00 PM"`

#### Scenario: Language without a pattern
- **GIVEN** the property "time" is mapped with `pattern: { de: "HH:mm 'Uhr'" }`
- **WHEN** the English page is published
- **THEN** its data has no property "time"

### Requirement: Language of a record for formatting
Values formatted in the record's language SHALL use the locale of the site language the record belongs to. A record of all languages (-1), or of a table without a language field, SHALL use the site's default language. Data mapped against a file reference SHALL use the language of the reference.

#### Scenario: Record of all languages
- **GIVEN** a property mapped as `date` with `pattern: EEEE` on a record with the language -1 of a German default site
- **WHEN** the record is published
- **THEN** the weekday is in German

### Requirement: File size in the record's language
The converter `fileSize` SHALL turn a number of bytes into text: the number in the largest unit of base 1024 that keeps it at 1 or more, rounded to two decimals (bytes without decimals), a space and the unit, from `B, KB, MB, GB, TB, PB`. The separators SHALL follow the locale of the record's language. Values that are not a whole number of zero or more SHALL leave the property out.

#### Scenario: Size in German
- **GIVEN** the property "size" of a file is mapped from the field `size` as `fileSize`
- **WHEN** a German element with a file of 526,797 bytes is published
- **THEN** the file's data contains `size: "514,45 KB"`

#### Scenario: Size in English
- **WHEN** the English element with the same file is published
- **THEN** the file's data contains `size: "514.45 KB"`

#### Scenario: Small file
- **WHEN** an element with a file of 800 bytes is published in English
- **THEN** the file's data contains `size: "800 B"`

#### Scenario: Raw and formatted size side by side
- **GIVEN** the file's data maps `bytes` from `size` as `integer` and `size` from `size` as `fileSize`
- **WHEN** an English element with a file of 526,797 bytes is published
- **THEN** the file's data contains `bytes: 526797` and `size: "514.45 KB"`

### Requirement: Options of the file size
The converter `fileSize` SHALL accept the options `decimals` (a whole number of zero or more), `decimalSeparator` and `thousandsSeparator` (texts), and `units` (a list of six texts that replace `B` to `PB`). Given options SHALL override the defaults. The check of the mapping SHALL report option values of the wrong kind.

#### Scenario: Separators fixed by the mapping
- **GIVEN** the property "size" is mapped as `fileSize` with `decimalSeparator: "."`
- **WHEN** a German element with a file of 526,797 bytes is published
- **THEN** the file's data contains `size: "514.45 KB"`

#### Scenario: No decimals and own units
- **GIVEN** the property "size" is mapped as `fileSize` with `decimals: 0` and `units: [Byte, KiB, MiB, GiB, TiB, PiB]`
- **WHEN** an English element with a file of 2,831,155 bytes is published
- **THEN** the file's data contains `size: "3 MiB"`

#### Scenario: Wrong option value
- **GIVEN** a property mapped as `fileSize` with `units: [B, KB]`
- **WHEN** the mapping is checked
- **THEN** the check reports that `units` is a list of six texts
