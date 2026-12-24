# Tasks

## 1. Language of a record

- [x] 1.1 Helper that resolves the ICU locale of a record's site language from the table's language field (default language for -1, 0, missing field, unknown id), with unit tests
- [x] 1.2 Check that data mapped against a file reference gets the reference's language (unit test with a reference record)

## 2. Date pattern

- [x] 2.1 `DateConverter`: option `pattern` as text or as a map of language codes with `*`; check of the option (empty map, values that are not text, together with `format`)
- [x] 2.2 Format with `IntlDateFormatter` in the record's locale and the installation's time zone; `time` and `fallback` as before; missing language entry leaves the property out
- [x] 2.3 Unit tests for the scenarios of "Date formatted by a pattern" and "Date pattern per language"

## 3. File size

- [x] 3.1 `FileSizeConverter` (`fileSize`) with base 1024, units B to PB, two decimals, whole bytes, separators of the locale, half-up rounding
- [x] 3.2 Options `decimals`, `decimalSeparator`, `thousandsSeparator`, `units` with their check
- [x] 3.3 Unit tests for the scenarios of "File size in the record's language" and "Options of the file size"
- [x] 3.4 Functional test: a file list mapped with raw and formatted size side by side

## 4. Documentation and checks

- [x] 4.1 `Documentation/Mapping/Converters.rst`: `pattern` on `date`, new `fileSize`, example with raw and formatted values together
- [x] 4.2 `CHANGELOG.md` under Unreleased
- [x] 4.3 `composer test:unit`, `composer test:functional`, `composer phpstan`, PHP lint, and `openspec validate --all --strict` pass
