## Why

A list of pages often names its starting point by a page id, as a FlexForm (`settings.startingpoint`) or a site setting stores it. Sites commonly keep records such as articles or events in a folder, sometimes with spacers per year below it. Folders and spacers are not published: their subpages appear on the Fortlet site below the nearest page above them. `id` and `ids` still give the id of the folder, a page the target never receives, so the target finds nothing below it and the list stays empty.

## What Changes

- When `id`, `ids` or a converter built on them gives the id of a page that is a folder or a spacer, it gives the id of the nearest page above it that is not a folder or spacer, the same page that is the parent of its subpages on the target. Whether the folder or spacer itself is hidden does not matter, as for the parent of its subpages.
- A folder or spacer without such a page in the site gives no id.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `content-mapping`: folders and spacers give the id of the page above them.

## Impact

- `RelatedIdsConverter` (with `PageChainReader`), so `id`, `ids` and converters of installations that extend it.
- Functional test of the page selections.
- `Documentation/Mapping/Converters.rst`, `CHANGELOG.md`.
- Lists whose starting point is a folder show the pages below the page above the folder, which includes the pages lifted out of the folder.
