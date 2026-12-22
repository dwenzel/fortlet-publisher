# Proposal

## Why

A target may expect one value that TYPO3 keeps in several fields. Two cases cannot be mapped today:

- Several checkboxes of a content element that together say what a template hides. The target expects a single list of names, as the converter `map` already gives for one field.
- An event whose date and time of day are kept in separate fields. The target expects one ISO 8601 date-time, so that it can format the time in the reader's language. When the end date is empty, the end time belongs to the start date.

## What Changes

- New converter `flags`: reads no field. Its option `values` names fields of the same record, each with an entry (a plain value or a list). It gives the entries of the fields that hold a value, in the order of `values` and without repeats. When no field holds a value, the property is left out.
- The converter `date` gets two options:
  - `time`: a field of the same record that holds the time of day in seconds since midnight, as TYPO3 stores time fields. That time is added to the date in the installation's time zone. A time of 0 or an empty time counts as not set, and the property is left out.
  - `fallback`: a field of the same record that is read when the property's field holds no date, for example the start date for an end time.
- `time` is allowed only with the format `datetime`, which is the default. The file check reports `time` with the format `date`, and `time`, `fallback` or the keys of `values` that are not field names.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `content-mapping`: adds the converter `flags` and the options `time` and `fallback` of the converter `date`.

## Impact

- `Classes/Mapping/Converter/DateConverter.php`: new options.
- New `Classes/Mapping/Converter/FlagsConverter.php`, registered as a built-in converter.
- `README.md`: the converter table.
- Unit tests for both converters, and a functional test that maps a record with these fields.
- No change to the data contract of the Fortlet server, and no change for existing mappings.
