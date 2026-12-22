## MODIFIED Requirements

### Requirement: Sizes
The option `sizes` SHALL name the sizes of an image, each with any of `width`, `height`, `maxWidth` and `maxHeight` in pixels, cut from the crop variant named by `cropVariant` (default `default`) of the reference. A size MAY name its own `cropVariant`, which SHALL replace the image's crop variant for that size only. A size without dimensions SHALL be the cropped image at its own size. The image SHALL be produced by the CMS before the page is published, never later on request.

#### Scenario: Size with a maximum width
- **GIVEN** an image of 2400 by 1350 pixels and the size `m: { maxWidth: 640 }`
- **WHEN** the image is mapped
- **THEN** the size `m` is a file of 640 by 360 pixels that exists when the page is published

#### Scenario: Crop variant
- **GIVEN** the reference has a crop for the variant `mobile` and the mapping sets `cropVariant: mobile`
- **WHEN** the image is mapped
- **THEN** every size is cut from that crop

#### Scenario: Crop variant of one size
- **GIVEN** the reference has crops for the variants `default` and `portrait`, and the sizes `s: { maxWidth: 640 }` and `m: { maxWidth: 360, cropVariant: portrait }`
- **WHEN** the image is mapped
- **THEN** the size `s` is cut from the crop `default` and the size `m` from the crop `portrait`

## ADDED Requirements

### Requirement: Files of every type
The converters `file` and `files` SHALL behave as `image` and `images`, with the same options, and are meant for files that are not shown as images, such as documents. Inside the data of an image or a file, the converter `fileUrl` SHALL give the absolute address of the original file, for files of every type, without a size. Its address SHALL follow the rules for absolute addresses of images.

#### Scenario: List of documents
- **GIVEN** a download element references a PDF and a spreadsheet in its field `media`
- **WHEN** it is mapped with `{ field: media, as: files, data: { url: { as: fileUrl }, title: title } }`
- **THEN** the property is a list of two objects, each with the absolute address of the original file and its title

#### Scenario: Original of an image
- **GIVEN** an image of 2400 by 1350 pixels
- **WHEN** its data maps `download: { as: fileUrl }`
- **THEN** `download` is the address of the original file, not of a scaled size

### Requirement: Fields of the file
Inside the data of an image or a file, the fields `name`, `size` and `extension` SHALL be read from the file: its name, its size in bytes, and its file extension. They SHALL be converted like any field, for example `size` with `integer`.

#### Scenario: Size and extension of a document
- **GIVEN** a referenced file "report-2026.pdf" of 1,290,000 bytes
- **WHEN** it is mapped with `data: { size: { field: size, as: integer }, extension: extension, name: name }`
- **THEN** the object has the size 1290000, the extension "pdf" and the name "report-2026.pdf"

### Requirement: Checking file properties
The mapping file check SHALL report, with their location: a `fileUrl` outside the data of an image or a file, a `fileUrl` with a `size`, and a size whose `cropVariant` is not a non-empty text.

#### Scenario: File address outside a file
- **WHEN** a content type maps `url: { as: fileUrl }` directly in its data
- **THEN** the file is reported as invalid, with the location of that property
