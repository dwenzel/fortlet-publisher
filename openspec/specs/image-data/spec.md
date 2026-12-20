# image-data Specification

## Purpose

Publishing images of file reference fields as data, in the shape the templates read: which references are published, the sizes and their absolute addresses, the properties of each image, and the checks of the mapping file.

## Requirements

### Requirement: Image converters
The converter `image` SHALL compute an object for the first published reference of a file reference field, and `images` a list with one object per published reference, in their sorting order. The properties of each object SHALL be given by the option `data`. A field without a published reference SHALL give no value, so the property is left out.

#### Scenario: One image
- **GIVEN** a text element references the image "team.jpg" in its field `image`
- **WHEN** the element is mapped with `{ field: image, as: image, data: { alt: alternative } }`
- **THEN** the property is an object with the image's alternative text

#### Scenario: Several images
- **GIVEN** a gallery element references three images in its field `image`
- **WHEN** the element is mapped with `as: images`
- **THEN** the property is a list of three objects in the order of the references

#### Scenario: No image
- **WHEN** an element without a reference in its field `image` is mapped with `as: image`
- **THEN** the property is left out

### Requirement: References that are not published
A reference SHALL NOT be published if it is hidden, deleted, outside its start and end time, or if its file is missing, deleted or not readable.

#### Scenario: Hidden reference
- **GIVEN** an element references two images and the first reference is hidden
- **WHEN** the element is mapped with `as: image`
- **THEN** the object describes the second image

### Requirement: File types
The option `fileTypes` of `image` and `images` SHALL limit the published references to files of the listed types: `image`, `video`, `audio`, `text` or `application`. Without it, files of every type SHALL be published.

#### Scenario: Only images of a media field
- **GIVEN** a text and media element references a video and then an image in its field `assets`
- **WHEN** the element is mapped with `{ field: assets, as: image, fileTypes: [image], data: { ... } }`
- **THEN** the object describes the image

### Requirement: Sizes
The option `sizes` SHALL name the sizes of an image, each with any of `width`, `height`, `maxWidth` and `maxHeight` in pixels, cut from the crop variant named by `cropVariant` (default `default`) of the reference. A size without dimensions SHALL be the cropped image at its own size. The image SHALL be produced by the CMS before the page is published, never later on request.

#### Scenario: Size with a maximum width
- **GIVEN** an image of 2400 by 1350 pixels and the size `m: { maxWidth: 640 }`
- **WHEN** the image is mapped
- **THEN** the size `m` is a file of 640 by 360 pixels that exists when the page is published

#### Scenario: Crop variant
- **GIVEN** the reference has a crop for the variant `mobile` and the mapping sets `cropVariant: mobile`
- **WHEN** the image is mapped
- **THEN** every size is cut from that crop

### Requirement: Properties of an image
Inside the `data` of an image, the converters `imageUrl`, `imageWidth` and `imageHeight` SHALL compute the address, width and height of the size named by their option `size`. Fields SHALL be read from the reference, and where the reference leaves them empty, from the metadata of the file. All other converters SHALL work as elsewhere, including `object` to shape the data.

#### Scenario: Shape for the templates
- **GIVEN** the sizes `s`, `m` and `l` and the data `{ sources: { as: object, data: { small: { as: imageUrl, size: s }, large: { as: imageUrl, size: l } } }, img: { as: object, data: { src: { as: imageUrl, size: s }, width: { as: imageWidth, size: s }, alt: alternative } } }`
- **WHEN** the image is mapped
- **THEN** the property holds `sources` with two addresses and `img` with an address, a width and the alternative text

#### Scenario: Alternative text from the file
- **GIVEN** the reference has no alternative text and the file's metadata has "Our team"
- **WHEN** the image is mapped with `alt: alternative`
- **THEN** `alt` is "Our team"

### Requirement: Absolute addresses of images
Every address of an image SHALL be absolute. An address the file storage gives as absolute SHALL be published unchanged. Other addresses SHALL be completed with the base address for files of the target the data is sent to.

#### Scenario: Address on the file host
- **GIVEN** the target sets `fileBaseUrl: https://cms.example.org`
- **WHEN** an image in the local file storage is published to that target
- **THEN** its addresses start with `https://cms.example.org/`

### Requirement: Files that are not scaled
A vector image (SVG) SHALL be published with the address of the original file for every size, with the dimensions of the original. A file that is not an image SHALL give its address for every size and no width or height.

#### Scenario: Logo as SVG
- **GIVEN** the site's logo is an SVG file
- **WHEN** it is mapped with the sizes `s` and `m`
- **THEN** both sizes are the address of the SVG file

### Requirement: Images wherever data is mapped
The image converters SHALL work wherever data is mapped from a record: in pages, content elements, related records, and in data that an installation's own converters or shared document sources map from a record with the mapping's converters. The references SHALL be read from the record being mapped.

#### Scenario: Logo in the header of a section
- **GIVEN** an installation's converter maps the header from the section's root page, which references a logo in its field `logo`
- **WHEN** a page of the section is published with `logo: { field: logo, as: image, ... }` in the header's data
- **THEN** the page's header holds the logo's image data

### Requirement: Checking image properties
The mapping file check SHALL report, with their location: an image property without `data`; a `fileTypes` value that is not a list of known file types; a size with an unknown dimension key or a dimension that is not a positive whole number; an `imageUrl`, `imageWidth` or `imageHeight` naming a size the image does not define, or used outside the `data` of an image.

#### Scenario: Unknown size
- **GIVEN** an image defines the sizes `s` and `m`
- **WHEN** its data uses `{ as: imageUrl, size: xl }`
- **THEN** the file is reported as invalid, with the location of that property and the unknown size

#### Scenario: Address outside an image
- **WHEN** the data of a content element uses `{ as: imageUrl, size: s }` directly
- **THEN** the file is reported as invalid, with the location of that property
