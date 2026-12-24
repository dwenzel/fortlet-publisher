# Proposal

## Why

Templates written for a TYPO3 site often get their values already formatted: a date such as "09.10.25" or "Freitag", a time such as "14:00 Uhr", a file size such as "514.45 KB". The extension sends only raw values (ISO dates, bytes). So each template set has to format them again in its own templates. That is a copy of the site's templates kept only to format values. Formatting in the language of the record is generic TYPO3 work. It belongs in the extension, next to the raw values, so that the original templates can render the data as they are.

## What Changes

- The converter `date` gets the option `pattern`: the date is formatted with an ICU date pattern (for example `dd.MM.yy`, `EEEE`, `HH:mm 'Uhr'`) in the locale of the record's language, instead of ISO 8601. The pattern can be one string or one per language, by language code with `*` for other languages. `time` and `fallback` work as before. `format` and `pattern` exclude each other.
- New converter `fileSize`: a number of bytes as text with a unit, for example "514.45 KB". Base 1024, two decimals. The decimal and thousands separators follow the locale of the record's language. Options `decimals`, `decimalSeparator`, `thousandsSeparator` and `units` override this.
- The mapping can send the raw and the formatted value side by side under different keys, by mapping the same field twice. That works already and needs no change. The documentation shows it.
- Documentation of both converters, with an example of raw and formatted values together.

Not part of this change: moving the label converter of an installation into the extension. That stays with the evaluation of generic converters.

## Capabilities

### New Capabilities

none

### Modified Capabilities

- `content-mapping`: new requirements for a date pattern in the record's language and for a file size in the record's language. The requirement "Converters" lists the file size among the converters the extension provides.

## Impact

- `Classes/Mapping/Converter/DateConverter.php`: the option `pattern`. A new `Classes/Mapping/Converter/FileSizeConverter.php`. Possibly a small helper for the locale of a record's language, next to `LocaleFormat`.
- Needs the PHP extension `intl`. TYPO3 13 and 14 require it already, so there is no new dependency.
- Docs: `Documentation/Mapping/Converters.rst`. `CHANGELOG.md` under Unreleased.
- Existing mappings do not change. Without `pattern` the converter `date` stays as it is.
- Follow-up outside this repository: the installation's mapping configures the formatted values, and its template set drops the copies that only format.
