# Proposal

## Why

Published pages carry no images yet: the mapping can only publish fields, links and records, and a file reference field has no converter. The Fortlet server now accepts files by external address and delivers the address as published, so the publisher can publish image data in the shape the templates read, with the addresses of image sizes TYPO3 has already produced. The addresses must be absolute. The host that serves the files is not always the host of the site's base URL, and it can differ per target (for example the CMS for a preview, a content delivery host for production), so each target needs its own setting.

## What Changes

- New converters for file reference fields:
  - `image` computes an object for the first visible reference.
  - `images` computes a list of objects, one per visible reference.
  - Both take a crop variant, named `sizes` (each a width, height, maximum width or maximum height), and `data`: the properties of each image object, shaped as the templates need them.
- Inside `data`:
  - `imageUrl` gives the absolute address of a size; `imageWidth` and `imageHeight` give its dimensions.
  - Plain fields read from the file reference, falling back to the file's metadata (for example `alternative`, `title`, `description`).
- Sizes are produced by TYPO3's image processing when the page is mapped. Processing is not deferred, even in a backend request, so every published address points to an existing file.
- New target setting `fileBaseUrl` in each entry of `fortletTargets`:
  - It is the absolute base address for files whose storage gives no absolute URL, for the data sent to that target.
  - Without it, the host of the site's base URL is used, as for file links today.
  - File links in rich text and link fields use the same base address.
- Pages and shared documents are mapped for the target they are sent to, so their file addresses can differ per target. **BREAKING** for installations with their own implementations:
  - `PageMapper::map()` and `SharedSource::document()` get the target as an additional parameter.
  - An installation's own page mapper or shared source has to accept it.
- The mapping file check reports image properties with sizes that do not exist, invalid size options, and image converters used outside an image's `data`.
- The converters work wherever data is mapped from a record. That includes data an installation maps from a root page for its header and footer, for example logos.

## Capabilities

### New Capabilities
- `image-data`: publishing images of file reference fields as data: which references are published, the sizes and their absolute addresses, the properties of each image, and the checks of the mapping file.

### Modified Capabilities
- `content-mapping`: links to files resolve to absolute addresses on the target's base address for files.
- `publishing-targets`: a target can set the base address for files.

## Impact

- Code:
  - New converters under `Classes/Mapping/Converter/`, with a service for absolute file addresses.
  - `LinkResolver` uses that service.
  - `TargetConfigurationParser` and `Target` read and check `fileBaseUrl`.
  - `ConversionContext` carries the target and the current file reference.
  - The target is passed through `PageMapper`, `DataMapper` and `SharedSource`, and their callers: page actions, scheduled run, queue sender, shared publisher.
- **BREAKING**: own implementations of `PageMapper` and `SharedSource` must accept the target.
- Published data: pages and items carry image data and absolute addresses. File links sent to a target with `fileBaseUrl` change their host, so the data differs from the last publication and the page is sent again on its next publication.
- Mapping per target maps a page once for each target it is sent to. Processed images are shared, because the sizes do not depend on the target.
- Files: processed files must stay where TYPO3 put them. Clearing the processed files breaks published addresses until the pages are published again.
- No change to the Fortlet server: it stores and delivers the addresses as published. Template sets declare image properties in their type definitions as they choose.
- The mapping of an installation (which fields, sizes and shapes) is configured in its mapping file and is not part of this change.
