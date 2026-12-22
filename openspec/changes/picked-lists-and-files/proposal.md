# Proposal

## Why

Several common content elements cannot be mapped yet. Most of what they show can already be mapped with the existing converters: headlines, rich text, links, images, related records as independent items, containers with slots. Four pieces are missing:

- **Lists of pages picked by hand.** Editors pick pages in a relation field, and the list keeps their order. Typical cases are a teaser list of chosen pages and a teaser for one chosen page. Selections only order pages by their properties. Copying the picked pages' data into the element would go stale when a picked page changes.
- **Download lists.** The image converters publish any file, but give its address only through a size (`imageUrl`). Name, size in bytes and extension can be read, but nothing describes how. A list of documents should not need image sizes.
- **Different crops per size.** A picture may use a portrait crop for one size and the default crop for another. Today the crop variant applies to the whole image.
- **Plain text from markup.** Teaser texts and short rich text fields are shown as plain text, shortened by the template. TYPO3 strips the markup when it renders them. The mapping sends the markup, so the template shows tags or cuts them in half.

## What Changes

- `selection` gets the option `ids`: the pages or items picked in a relation field, sent in the editor's order. With `ids`, `types` becomes optional, and `order`, `filter` and `below` are not allowed. `limit` stays allowed.
- `ids` gets the option `translated`: for a record mapped in another language, it gives the ids of the picked records' translations in that language. Records without a translation are left out.
- New converter `fileUrl`, inside the data of an image or file: the address of the original file on the file host of the target, for files of every type. It needs no size.
- New converters `file` and `files`, with the same behaviour and options as `image` and `images`. They are meant for documents, where the mapping names no sizes.
- The file's own fields `name`, `size` (bytes) and `extension` are documented as readable in the data of an image or file. They already are, because the data is mapped against the reference merged with its file.
- A size may name its own crop variant (`cropVariant`), which replaces the image's crop variant for that size.
- `text` gets the option `stripTags`: it removes markup, decodes entities and collapses white space. The result is plain text, as TYPO3 gives it when it crops texts with `stripHtml`.
- `fortlet:mapping:check` reports wrong uses of these options.

The Fortlet server must accept selections with `ids`. That is a change on the server side, proposed there. The publisher only sends the new form when the mapping uses `ids`. Shortening texts stays the template's job.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `content-selections`: selections of picked pages or items, in the order of the relation, without types.
- `content-mapping`: `ids` with `translated`, `text` with `stripTags`.
- `image-data`: `file`/`files` and `fileUrl`, the file's own fields, a crop variant per size.

## Impact

- Code: `SelectionConverter`, `SelectionPart` (or a new part for ids), `RelatedIdsConverter`/`IdsConverter`, `TextConverter`, `AbstractImageConverter` (sizes with crop variants), new `FileUrlConverter`, registration of `file`/`files`, the mapping check, README.
- Contract: a selection may carry `ids` instead of a type and an ordering. Targets that do not accept it reject the element. Only mappings that use `ids` send it.
- Tests: unit tests of the converters and the checks; functional tests with the fixture extension, covering picked pages in two languages, a PDF in a file list, and a portrait crop for one size.
- No database changes, no changes to publishing, status or the queue. Picked pages are referenced, not copied, so a change to a picked page shows without publishing the list again.
