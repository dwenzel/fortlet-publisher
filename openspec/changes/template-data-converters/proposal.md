# Proposal

## Why

Templates of a frontend often expect their data in a shape the record does not have. Typical cases in a real template set:

- **Nested objects.** A page template reads `pageTitle.headlineH1.headline`, a value taken from the page's title.
- **Values from a fixed table.** A text and media template expects `modifier` with values such as `above`, `left` or `float-right`, derived from the number stored in the image orientation field.
- **Presence flags.** The same template reads `contentText`, which is set when the element has text.

A mapping file can name only one field per property and convert its value. Objects come only from related records, and there is no lookup and no presence check. An installation would have to write a converter for each of these common, generic shapes.

## What Changes

- New converter **`object`**: builds an object from properties of the same record, given as nested `data`, in the same notation as everywhere in the file. It reads no field of its own and may be nested.
- New converter **`map`**: looks the field's value up in a table (`values`) and returns the matching value; an optional `default` applies to values not in the table, otherwise the property is left out.
- New converter **`present`**: `true` when the field has a value (not empty, not only whitespace, not `0`), otherwise `false`.
- The mapping file accepts properties without `field` for converters that read no field (`object`). Converters of an installation can declare the same.
- The file check reports a missing `values` for `map`, a missing `data` for `object`, and nested problems with their location.

Not part of this change: shapes specific to one site, such as an object whose key depends on a field's value (for example a headline under `h2`, `h3` or `h4` by its level). These stay converters of the installation.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `content-mapping`: adds requirements for the converters `object`, `map` and `present` and for properties without a field. This capability is introduced by the change `map-page-content`, which is implemented but not yet archived; this change only adds a requirement, so the order of archiving does not matter.

## Impact

- New converters under `Classes/Mapping/Converter/`, a marker for converters that read no field, and a small change in `MappingParser` (field optional for such converters).
- README: the converter table and an example.
- No changes to the published format, the client or the database.
