## Why

A vector image (SVG) is published with the dimensions of the original file for every size. TYPO3 itself fits an SVG into the box of each size, as it does for other images: a logo of 345×147 with `maxWidth: 260` and `maxHeight: 60` is rendered as 141×60. Templates that print `width` and `height` from the data therefore show SVGs larger than the CMS does.

## What Changes

- An SVG is produced for each size by TYPO3's own image processing, as other images are. Its width and height are fitted to the size's dimensions in the original's aspect ratio, never larger than the original.
- The address stays that of the original file, unless a crop area of the size's crop variant applies; then it is the cropped SVG TYPO3 produces, as in the CMS.
- An SVG without dimensions gets the dimensions TYPO3 assumes for it.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `image-data`: SVG sizes have the dimensions TYPO3 gives them.

## Impact

- `ImageSizes` (the special case for SVG is removed).
- Functional test of the image converters, with a size that scales the test logo.
- `Documentation/Mapping/Images.rst`, `CHANGELOG.md`.
