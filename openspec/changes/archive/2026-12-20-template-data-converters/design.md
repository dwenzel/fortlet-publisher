## Context

`MappingParser` turns each property into a `PropertyMapping` (field, converter, options); an option named `data` is already parsed into nested property mappings, as used by the `records` converter. `DataMapper` maps a record's properties, leaving out `null`, `''` and `[]`. `ConversionContext` holds table, record and site and offers `mapData(table, record, properties)`. A property must name a field unless it is a fixed `value`.

## Goals / Non-Goals

**Goals:**
- Generic converters for nested objects, table lookups and presence flags, in the notation of the mapping file.
- Problems in their options reported by the file check with exact locations.

**Non-Goals:**
- Expressions or conditions in the mapping file.
- Site-specific shapes such as keys chosen by a field's value; installations write converters for them.

## Decisions

### `object` maps the same record again

`object` calls `ConversionContext::mapData()` with the context's own table and record and its `data` option. Nesting works because each nested `object` property does the same. An object whose properties are all left out is empty and therefore left out itself, consistent with the rest of the data.

### Converters that read no field

A marker interface `ReadsNoField` (on `object`, open to converters of an installation) tells the parser that a property with this converter has no `field`, and that a `field` there is a mistake. `DataMapper` passes `null` as value to such converters. A marker keeps the `Converter` interface unchanged for existing converters.

*Alternative:* allowing `field` to be optional for every converter. Rejected: a forgotten field would then be silent instead of a reported problem.

### `map` compares as text

Values in YAML tables may be read as integers or strings (`0:` vs. `'0':`); the field's value is compared as text with the table's keys as text. Results may be any scalar. Without `default`, an unknown value leaves the property out; `default: null` is not distinguished from no default.

### `present` follows the meaning of "the element has text"

`null`, `''`, text of only whitespace, `0` and `'0'` count as absent; everything else, including markup, counts as present. This matches how content elements are commonly checked in TYPO3 (`!empty()`), extended by whitespace. It returns a boolean, which the data keeps (only `null`, `''` and `[]` are left out).

## Risks / Trade-offs

- [Deeply nested objects make the file harder to read] → Nesting is optional; the README shows a short example.
- [`present` on rich text with only empty paragraphs counts as present] → Same as TYPO3's own check; a later option could strip markup if needed.

## Migration Plan

None; existing mapping files stay valid.
