# Tasks

## 1. Picked entries

- [ ] 1.1 Add the part `ids` to `SelectionMapping`. In the parser:
  - accept a selection with `ids` and without `types`;
  - report `order`, `filter` and `below` next to `ids`;
  - keep the problem for a selection without both `types` and `ids`.

  Verify with parser tests for "Invalid options" and "Ordering with picked entries".
- [ ] 1.2 In `SelectionConverter`:
  - compute `ids` as a list of ids, sent under `ids` in the relation's order;
  - leave the whole property out when the list is empty and has no fallback, also with `types`;
  - send no `type` and record no types without `types`;
  - keep `limit`.

  Verify with unit tests for "Teaser list of picked pages", "One picked page", "Nothing picked" and "Nothing picked, with a type".
- [ ] 1.3 Leave selections with `ids` and without `types` out of `SelectionTypeCollector` and the target check. Verify with a test for "Picked pages of any type".
- [ ] 1.4 Add the option `translated` to `ids` and `id`. In a language other than the default:
  - look up each related record's translation in the language of the mapped record (page overlay for pages, record overlay for other tables);
  - give the translation's id;
  - without one, follow the site language's `fallbackType` and `fallbacks`: in `strict`, leave the record out; otherwise give the id of the first visible version in the fallback languages, in their order.

  Verify with functional tests for both "Picked pages of a translated element" scenarios (strict and fallback, using two fixture site languages) and for "Element in the default language".

## 2. Files

- [ ] 2.1 Register `file` and `files` as names of the image converters, with the same options and checks. Add `fileUrl`, which:
  - gives the original file's public URL, completed by `FileAddresses`;
  - records the file's use;
  - takes no `size`.

  Verify with unit tests for "List of documents" and "Original of an image", and with a functional test with a PDF in a fixture element.
- [ ] 2.2 Confirm with a functional test that `name`, `size` and `extension` are read from the file, and that the reference's empty fields fall back to the metadata ("Size and extension of a document"). Fix the merge if a reference field hides a file field.
- [ ] 2.3 Report `fileUrl` outside the data of an image or file, and `fileUrl` with `size`. Verify with parser tests for "File address outside a file".

## 3. Crop variant per size

- [ ] 3.1 Accept `cropVariant` (a non-empty text) in a size, keep it with the size, and cut that size from it in `ImageSizes::crop()`. Report other values. Verify with a functional test for "Crop variant of one size", using a fixture reference with two crop variants, and with a parser test for an invalid variant.

## 4. Plain text

- [ ] 4.1 Add the option `stripTags` to `text`:
  - replace `</p>`, `<br>` and `</li>` by a space;
  - strip tags, decode entities, collapse white space including non-breaking spaces, and trim;
  - leave out an empty result.

  Report values other than booleans. Verify with unit tests for "Teaser text with markup", "Only markup" and "Invalid option value".

## 5. Documentation and checks

- [ ] 5.1 Describe in `README.md`:
  - picked entries under "Lists of pages", including the server version needed and the strict language rule of `translated`;
  - `file`, `files`, `fileUrl` and the file's fields under "Images";
  - `cropVariant` per size;
  - `stripTags` in the converter table.
- [ ] 5.2 Run unit and functional tests, PHPStan and `openspec validate --all --strict`; all pass.

## Workflow follow-up

- The server change that accepts `ids` in selections is proposed in the Fortlet server repository; the end-to-end check waits for it.
- Use the additions in an installation's mapping (outside this repository) and check it on a test server.
- Archive the change after the merge.
