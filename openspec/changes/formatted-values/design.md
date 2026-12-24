# Design

## Context

See proposal.md for the reasons. Converters get the record, the site and the target through `ConversionContext`. The context carries no language, but the record row has the language field of its table (`sys_language_uid` for pages, content and file references). `LocaleFormat` already turns a site language into the Fortlet locale (`de-DE`). The PHP extension `intl` (ICU) is required by TYPO3 13 and 14.

## Goals / Non-Goals

Goals: formatted dates and file sizes in the language of the record, configured in the mapping, beside the raw values.

Non-goals:
- labels from language files (that is part of the evaluation of generic converters);
- number formatting in general;
- relative dates ("in 3 days");
- formatting on the Fortlet server.

## Decisions

### ICU patterns, not PHP `date()` formats

`IntlDateFormatter` with a pattern gives weekday and month names in the locale (`EEEE` → "Freitag" / "Friday"), and literal text in quotes (`HH:mm 'Uhr'`). PHP `date()` gives only English names. `strftime` is removed from PHP. ICU patterns are also what Fluid's `f:format.date` accepts for localized output in TYPO3 13.

### `pattern` replaces the ISO output instead of adding a second key

A property has one value. To send raw and formatted values, the mapping maps the same field twice under two keys, as it already does for other values. Nesting a formatted value inside the raw one would change the shape the templates read.

### Patterns per language as a map with `*`

Some literal text and orders differ between languages ("14:00 Uhr", "2:00 PM"). A map keyed by language code (from the site language's locale, for example `de`) keeps that in the mapping. `*` covers the other languages. A missing entry leaves the property out instead of guessing.

### Language of the record

A small helper resolves the record's site language:
- read the table's language field from TCA (`Tca::ctrlField($table, 'languageField')`);
- take the site language with that id, or the default language for -1, 0, a missing field or an unknown id.

It returns an ICU locale such as `de_DE`. `DateConverter` and `FileSizeConverter` use it. In data mapped against a file reference, the context's record is the reference, so its language is used.

### File size like Fluid's `f:format.bytes`, separators from the locale

- base 1024;
- units `B, KB, MB, GB, TB, PB`;
- two decimals, and whole numbers for bytes.

`NumberFormatter` with the locale gives the separators. With `decimalSeparator` or `thousandsSeparator` the converter uses `number_format` with the given separators and takes the other separator from the locale. An installation whose templates show "514.45 KB" on German pages, as the CMS did, sets `decimalSeparator: "."`.

## Risks / Trade-offs

- [ICU versions differ in some locale data, for example narrow spaces before "PM" in newer ICU] → Tests use patterns whose output is stable (`dd.MM.yy`, `EEEE`, `HH:mm`). The scenario with `h:mm a` is tested by comparing with the output of `IntlDateFormatter` in the same runtime, not with a fixed string.
- [`HALF_EVEN` rounding of `NumberFormatter` differs from `round()`] → Rounding is half up for both paths: round first, then format.

## Migration Plan

None. Without the new options the converters behave as before.
