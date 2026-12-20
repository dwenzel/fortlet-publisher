# Tasks

## 1. File addresses

- [x] 1.1 Read and check the optional `fileBaseUrl` of a target entry (absolute http or https address; an invalid value makes the target unusable with the reason) and keep it on `Target`; verify with unit tests of the parser and a functional test of the registry
- [x] 1.2 Pass the target through mapping: `PageMapper::map()`, `DataMapper::map()`, `SharedSource::document()` and `ConversionContext`, from the page actions, the scheduled run, the queue sender and the shared publisher; the mapping check passes none; verify that all existing tests pass with the target passed, and with functional tests that the target reaches a converter from each caller
- [x] 1.3 Add the service for absolute file addresses (absolute public URL as is, otherwise completed with the target's `fileBaseUrl` or the site's base URL; no address without a public URL) and use it in `LinkResolver` for file links; verify with functional tests of file links in rich text and link fields for two targets with different `fileBaseUrl`, and for a target without it

## 2. Image converters

- [x] 2.1 Add `image` and `images`: read the published references of the field in their order (leaving out hidden, deleted, timed-out references and missing files), map `data` against the reference's merged properties with the current reference and the sizes in the context; verify with functional tests over fixture files in a test storage: one image, several, none, a hidden reference, a missing file, the alternative text falling back to the metadata
- [x] 2.2 Add `imageUrl`, `imageWidth` and `imageHeight`: process each size once per reference with the crop of the chosen crop variant and without deferred processing, give the absolute address and the dimensions; SVG files with the original, other files with their address and no dimensions; verify with functional tests of a maximum width, a crop variant, a size without dimensions, an SVG, a PDF, a processed file that exists after mapping inside a backend request, and of the images in a converter that maps a root page's data
- [x] 2.3 Check image properties in the mapping file: `data` present, size keys and values, `imageUrl`, `imageWidth` and `imageHeight` with a known size and only inside an image's `data` (also inside nested `object` data); verify with unit or functional tests of the mapping check with the location of each error
- [x] 2.4 Add the option `fileTypes` to `image` and `images`: only files of the listed types are published; the check reports unknown types; verify with functional tests of a field with a video, a PDF and an image, and unit tests of the check

## 3. Documentation and integration

- [x] 3.1 Describe the image converters with an example for a `picture` shape and a flat `image` shape, `fileBaseUrl`, the special files, the new target parameter of own page mappers and shared sources, and that cleared processed files need republishing, in the README; verify by reading it against the specs
- [ ] 3.2 In the local TYPO3 13.4 installation against the Fortlet test server: set `fileBaseUrl` of the target `test` to the CMS host, map the image of text and media elements (images only) in the installation's mapping (a logo from a section's root page is covered by the functional tests; the installation's project logo is not a file reference and follows with its header images), publish a page, check that the published addresses are absolute and load from the CMS host, and that the page renders its images
- [ ] 3.3 Run `openspec validate publish-image-data --strict`, PHPStan, unit and functional tests, and confirm all CI jobs pass
