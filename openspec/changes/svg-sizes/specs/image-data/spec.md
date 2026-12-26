## MODIFIED Requirements

### Requirement: Files that are not scaled
A vector image (SVG) SHALL be produced for each size by TYPO3's image processing: its width and height fitted to the size in the original's aspect ratio, not larger than the original, and its address that of the original file unless a crop area applies. A file that is not an image SHALL give its address for every size and no width or height.

#### Scenario: Logo as SVG
- **GIVEN** the site's logo is an SVG file
- **WHEN** it is mapped with the sizes `s` and `m`
- **THEN** both sizes are the address of the SVG file

#### Scenario: SVG fitted to a size
- **GIVEN** an SVG of 200×50
- **WHEN** it is mapped with a size of `maxWidth: 100` and `maxHeight: 20`
- **THEN** that size has the width 80 and the height 20
