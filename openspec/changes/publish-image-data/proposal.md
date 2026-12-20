# Proposal

## Why

Published pages carry no images yet: the mapping can only publish fields, links and records, and a file reference field has no converter. The Fortlet server now accepts files by external address and delivers the address as published, so the publisher can publish image data in the shape the templates read, with the addresses of image sizes TYPO3 has already produced. The addresses must be absolute, and the host that serves the files is not always the host of the site's base URL, so it needs its own setting.

## What Changes

- New converters for file reference fields:
  - `image` computes an object for the first visible reference.
  - `images` computes a list of objects, one per visible reference.
  - Both take a crop variant, named `sizes` (each a width, height, maximum width or maximum height), and `data`: the properties of each image object, shaped as the templates need them.
- Inside `data`:
  - `imageUrl` gives the absolute address of a size; `imageWidth` and `imageHeight` give its dimensions.
  - Plain fields read from the file reference, falling back to the file's metadata (for example `alternative`, `title`, `description`).
- Sizes are produced by TYPO3's image processing when the page is mapped. Processing is not deferred, even in a backend request, so every published address points to an existing file.
- New site setting `fortletFileBaseUrl` next to `fortletTargets`:
  - It is the absolute base address for files whose storage gives no absolute URL.
  - Without it, the host of the site's base URL is used, as for file links today.
  - File links in rich text and link fields use the same base address.
- The mapping file check reports image properties with sizes that do not exist, invalid size options, and image converters used outside an image's `data`.
- The converters work wherever data is mapped from a record. That includes data an installation maps from a root page for its header and footer, for example logos.

## Capabilities

### New Capabilities
- `image-data`: publishing images of file reference fields as data: which references are published, the sizes and their absolute addresses, the properties of each image, and the checks of the mapping file.

### Modified Capabilities
- `content-mapping`: links to files resolve to absolute addresses on the site's file base address.
- `publishing-targets`: a site can set the base address for files, next to its targets.

## Impact

- Code:
  - New converters under `Classes/Mapping/Converter/`, with a service for absolute file addresses.
  - `LinkResolver` uses that service.
  - `TargetConfigurationParser` reads and checks `fortletFileBaseUrl`.
  - `ConversionContext` carries the current file reference.
- Published data: pages and items carry image data and absolute addresses. File links of sites with `fortletFileBaseUrl` change their host, so their checksums change and the pages show as edited until they are republished.
- Files: processed files must stay where TYPO3 put them. Clearing the processed files breaks published addresses until the pages are published again.
- No change to the Fortlet server: it stores and delivers the addresses as published. Template sets declare image properties in their type definitions as they choose.
- The mapping of an installation (which fields, sizes and shapes) is configured in its mapping file and is not part of this change.
