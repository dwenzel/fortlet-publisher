## ADDED Requirements

### Requirement: Entries of fields that are set
The extension SHALL provide the converter `flags`, which reads no field. Its option `values` names fields of the same record, each with an entry: a plain value or a list. The converter SHALL give the entries of the fields that hold a value other than an empty or blank text or `0`, in the order of `values` and without repeats. When no field holds a value, the property SHALL be left out.

#### Scenario: Two fields set
- **GIVEN** the property "hide" is mapped as `flags` with values `no_image: [picture, eventDate]` and `no_text: text`
- **WHEN** an element with both checkboxes set is published
- **THEN** its data contains `hide: ["picture", "eventDate", "text"]`

#### Scenario: One field set
- **WHEN** an element with only `no_text` set is published
- **THEN** its data contains `hide: ["text"]`

#### Scenario: No field set
- **WHEN** an element with neither checkbox set is published
- **THEN** its data has no property "hide"

#### Scenario: Entries without repeats
- **GIVEN** the values `a: [x, y]` and `b: [y, z]`
- **WHEN** an element with `a` and `b` set is published
- **THEN** the property is `["x", "y", "z"]`

### Requirement: Date and time of day from two fields
The converter `date` SHALL accept the option `time`, a field of the same record that holds the time of day in seconds since midnight. The time SHALL be added to the date in the installation's time zone, and the value SHALL be an ISO 8601 date-time with offset. A time of `0`, an empty time or a value of 86400 or more SHALL count as not set and leave the property out. `time` SHALL be used only with the format `datetime`.

#### Scenario: Date with a time of day
- **GIVEN** the property "startTime" is mapped from `start_date` as `date` with `time: start_time`, and the installation's time zone is Europe/Berlin
- **WHEN** a page with the start date 2027-03-12 and the start time 36000 is published
- **THEN** its data contains `startTime: "2027-03-12T10:00:00+01:00"`

#### Scenario: Offset of summer time
- **WHEN** a page with the start date 2027-07-12 and the start time 36000 is published
- **THEN** its data contains `startTime: "2027-07-12T10:00:00+02:00"`

#### Scenario: Time not set
- **WHEN** a page with a start date and the start time 0 is published
- **THEN** its data has no property "startTime"

#### Scenario: Time with the format date
- **WHEN** the mapping file maps a property as `date` with `time` and the format `date`
- **THEN** the file is reported as invalid, with the location of the property

### Requirement: Fallback field for a date
The converter `date` SHALL accept the option `fallback`, a field of the same record that is read when the property's own field holds no date. The option `time` SHALL apply to the date that is read.

#### Scenario: End time on the start date
- **GIVEN** the property "endTime" is mapped from `end_date` as `date` with `fallback: start_date` and `time: end_time`
- **WHEN** a page with the start date 2027-03-12, no end date and the end time 43200 is published
- **THEN** its data contains `endTime: "2027-03-12T12:00:00+01:00"`

#### Scenario: Own date given
- **WHEN** a page with the start date 2027-03-12, the end date 2027-03-13 and the end time 43200 is published
- **THEN** its data contains `endTime: "2027-03-13T12:00:00+01:00"`

#### Scenario: Neither date given
- **WHEN** a page with neither date is published
- **THEN** its data has no property "endTime"

### Requirement: Options that name fields
The file check SHALL report the options `time` and `fallback` of `date` and the keys of `values` of `flags` when they are not field names, with the location of the property.

#### Scenario: Missing values
- **WHEN** the mapping file maps a property as `flags` without `values`, or with a `field`
- **THEN** the file is reported as invalid, with the location of the property

#### Scenario: Time not a field name
- **WHEN** the mapping file maps a property as `date` with `time: [a, b]`
- **THEN** the file is reported as invalid, with the location of the property
