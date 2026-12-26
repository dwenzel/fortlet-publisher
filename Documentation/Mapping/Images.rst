..  _images:

================
Images and files
================

`image` and `images` publish the files of a file reference field in the sizes
the templates need. TYPO3 scales them when the page is published.

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    data:
      picture:
        field: assets
        as: image
        sizes:
          s: { maxWidth: 320 }
          m: { maxWidth: 640 }
          l: { maxWidth: 1280 }
        data:
          sources:
            as: object
            data:
              small: { as: imageUrl, size: s }
              medium: { as: imageUrl, size: m }
          img:
            as: object
            data:
              src: { as: imageUrl, size: l }
              width: { as: imageWidth, size: l }
              height: { as: imageHeight, size: l }
              alt: alternative

`data` is mapped against each file reference. Fields such as `alternative`,
`title` and `description` are read from the reference and, where it leaves them
empty, from the metadata of the file.

..  confval:: sizes
    :name: image-sizes
    :type: map

    The sizes by name, each with any of `width`, `height`, `maxWidth` and
    `maxHeight` in pixels. A size may name its own `cropVariant`.

..  confval:: cropVariant
    :name: image-cropVariant
    :type: string
    :default: `default`

    The crop variant of the reference the sizes are cut from.

..  confval:: fileTypes
    :name: image-fileTypes
    :type: list
    :default: all types

    Limits the references to files of the listed types: `image`, `video`,
    `audio`, `text`, `application`. For example `[image]` for a media field that
    also holds videos.

A size for small screens with a crop of its own:

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    sizes:
      l: { maxWidth: 1280 }
      s: { maxWidth: 360, cropVariant: portrait }

*   Hidden references, references outside their time window and missing files
    are left out. A field without a published reference leaves the property out.
*   An SVG file keeps the address of the original for every size, unless a crop
    area applies. Its width and height are fitted to each size as TYPO3 does,
    never larger than the original: a logo of 345×147 with `maxWidth: 260` and
    `maxHeight: 60` gets 141×60.
*   A file that is not an image, such as a PDF, gives its address for every size
    and no dimensions.

..  _documents:

Lists of documents
==================

In the data of an image or file, the fields `name`, `size` (in bytes) and
`extension` of the file can be read like other fields:

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    downloads:
      field: media
      as: files
      data:
        url: { as: fileUrl }
        title: title
        name: name
        size: { field: size, as: integer }
        extension: extension
