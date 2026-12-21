# Tasks

## 1. Converter `flags`

- [ ] 1.1 Add `FlagsConverter` (`ReadsNoField`, name `flags`, option `values`) and register it as a built-in converter:
  - map each named field with `present` through `mapNested`;
  - collect the entries of the fields that are set, in the order of `values`;
  - flatten list entries and drop repeats;
  - return an empty list when nothing is set, so the property is left out.

  Verify with unit tests for each scenario of "Entries of fields that are set".
- [ ] 1.2 Validate `values`: a non-empty map from field names to plain values or lists of them. Verify with parser tests for "Missing values" (also `flags` with a `field`) and add `flags` to the converter name lists in the tests.

## 2. Options `time` and `fallback` of `date`

- [ ] 2.1 Add the options `time` and `fallback` to `DateConverter`:
  - with `fallback`, read that field through `mapNested` when the own value gives no date;
  - with `time`, read the seconds since midnight, set hours, minutes and seconds on the date in the default time zone, and format as `datetime`;
  - a time of 0, empty, or 86400 or more leaves the property out.

  Verify with unit tests for each scenario of "Date and time of day from two fields" and "Fallback field for a date" (winter and summer offsets, timestamps and native dates), and an unchanged result without the options.
- [ ] 2.2 Validate the options: `time` and `fallback` are non-empty strings; `time` with `format: date` is a problem. Verify with parser tests for "Time with the format date" and "Time not a field name".

## 3. Mapping and documentation

- [ ] 3.1 Add a functional test that maps a fixture page with date, time and checkbox fields through a mapping file, covering a set time, a time of 0, an empty end date and the checkboxes.
- [ ] 3.2 Describe `flags` and the new `date` options in the converter table of `README.md`, including that the time zone is TYPO3's `SYS.phpTimeZone`.
- [ ] 3.3 Run unit and functional tests, PHPStan and `openspec validate --all --strict`; all pass.

## Workflow follow-up

- Use the new converters in the installation's mapping of dynamic teaser lists (outside this repository) and check it on a test server.
- Archive the change after the merge.
