## Why

The names of data properties, slots and menu lists in a mapping file become keys of JSON objects in the documents sent to a target. A name made only of digits, such as `0` or `2024`, is an integer key in PHP. Data or slots keyed `0`, `1`, … are then encoded as a JSON list instead of an object, and the target refuses the document with status 400. The mapping file is accepted, and the editor gets an error from the target that does not point to the file.

## What Changes

- The mapping file is invalid when a data property, a slot or a menu list has a name that is a whole number. The problem names the location, as for other problems of the file, so the console check and publishing report it before anything is sent.
- Names that contain any other character, such as `col1` or `07`, stay valid.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `content-mapping`: names of properties, slots and menu lists are not whole numbers.

## Impact

- `MappingParser`.
- Unit test of the parser.
- `Documentation/Mapping/PagesAndContent.rst`, `CHANGELOG.md`.
- Mapping files that use such names become invalid; they were not publishable before either, as the target refused their documents.
