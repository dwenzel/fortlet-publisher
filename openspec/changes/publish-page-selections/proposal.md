# Proposal

## Why

Many sites show lists of pages that TYPO3 computes when the page is rendered: the latest news, events or publications, filtered by category and page type, limited to a number of entries. A content element holds the settings, usually in a FlexForm, and a data processor runs the query.

The Fortlet server can compute such lists at delivery time from a selection: a description of what to pick, stored in the data of an item. The lists then stay current without publishing the pages that show them again. The publisher cannot send a selection today:
- no converter builds one;
- the settings of such elements are lists of uids in FlexForm fields (page types, categories, a starting point), and the mapping can neither convert a list of values nor turn uids into Fortlet ids;
- a FlexForm value can only be converted by a converter without options.

## What Changes

- New converter `selection`. It builds a selection of pages or items from the element's record: the types to pick, filters, ordering, limit, offset and the page below which to pick. Each part is a fixed value or a property mapping, with a fallback for when its value is empty. A filter whose value is empty is left out, and so are `below`, `limit` and `offset` when empty. This matches the usual TYPO3 behaviour that an empty setting does not restrict. One type is sent as a string, several as a list.
- New converters `id` and `ids`. They give the Fortlet id of the first related record, or the ids of all related records. The records come from a relation field, or from a list of uids with the option `table`, for values stored in FlexForms. Pages can then carry their categories as ids, and a selection can filter on them and limit to the pages below a starting point, without TYPO3 uids in the published data.
- `map` gets the option `list`: the value is split at commas, each part is looked up in `values`, and the result is the list of the entries found.
- The `convert` option of `flexform` accepts a property mapping with options, for example `{ as: map, list: true, values: {...} }`, besides a converter name.
- The check against the target's types also covers the types a selection can pick: the fixed ones, the `values` of a `map` used for the types, and the fallback.

The ordering and the data of the picked pages are configuration: the site mapping gives the page types the properties a list shows and orders by (for example a sort date as `date`). Leaving out the holding page, restricting to its language, and formatting dates are done by the Fortlet server at delivery.

## Capabilities

### New Capabilities

- `content-selections`: content whose data holds a selection that the target resolves at delivery, built from the element's settings.

### Modified Capabilities

- `content-mapping`:
  - converters for Fortlet ids of related records;
  - `map` for lists of values;
  - FlexForm values converted with options;
  - the check of the types a selection picks.

## Impact

- **Code:**
  - `Classes/Mapping/Converter`: new `SelectionConverter`, `IdConverter` and `IdsConverter`; `MapConverter` (list); `FlexFormConverter` and `ConversionContext` (convert with a nested property mapping);
  - `Classes/Mapping/Configuration`: parsing and validation of the selection options;
  - `Classes/Mapping/TypeCheck.php` and the mapping check command: types of selections.
- **Published data:** additive. A selection is an object in the data of an item or page, in the form the Fortlet server defines for selections. Several types per selection need a server that accepts a list of types.
- **Documentation:** the README sections on converters and an example of a list element.
- **Not affected:** publication, queue, scheduled runs and change detection. A list element is published like other content. Its entries are pages, published on their own.
- **Not in this change:**
  - fallback chains for teaser images, such as using a preview image when no teaser image is set;
  - lists of pages picked by hand (a static list), which keep their order;
  - several starting points in one list;
  - starting points without their subtrees.
