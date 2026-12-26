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

..  _online-media:

Videos on platforms
===================

A media field can reference a video on YouTube or Vimeo, which TYPO3 stores as a
file of its own (`.youtube`, `.vimeo`). `onlineMedia` maps the first such
reference. In its `data`, `imageUrl`, `imageWidth` and `imageHeight` give sizes
of the video's preview image, and `embedUrl`, `mediaId` and `mediaPlatform`
describe the video. A frontend shows the preview with a play button and loads
the player when the visitor asks for it.

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    data:
      video:
        field: assets
        as: onlineMedia
        sizes:
          s: { maxWidth: 320 }
          l: { maxWidth: 1280 }
        data:
          title: title
          caption: description
          player:
            as: embedUrl
            parameters:
              youtube: { rel: 0, loop: 1, playlist: '{id}' }
              vimeo: { title: 0, byline: 0 }
          preview:
            as: object
            data:
              small: { as: imageUrl, size: s }
              large: { as: imageUrl, size: l }
              width: { as: imageWidth, size: s }
              height: { as: imageHeight, size: s }

TYPO3 fetches the preview from the platform once, when it is first needed, and
scales it like an image. The sizes are JPEG files in the processing folder of the
file's storage, so they are uploaded to targets with `files: upload` and
addressed on the file host for others, as other images. If the platform gives
no preview (it cannot be reached, or the video is private), the sizes have no
value and the properties are left out.

The options `sizes`, `cropVariant` and `data` are those of `image`; `fileTypes`
is not used. Further options:

..  confval:: platforms
    :name: onlineMedia-platforms
    :type: list
    :default: all platforms TYPO3 has a helper for

    Limits the references to videos on the listed platforms, for example
    `[youtube]`.

..  confval:: previewField
    :name: onlineMedia-previewField
    :type: string

    A file reference field of the same record whose first published image is
    used for the sizes instead of the platform's preview, with its crop. The
    other properties still come from the video's reference.

The player
----------

`embedUrl` gives the address of the platform's player:

*   YouTube: `https://www.youtube-nocookie.com/embed/<id>`, or
    `https://www.youtube.com/embed/<id>` with `noCookie: false`
*   Vimeo: `https://player.vimeo.com/video/<id>` with `dnt=1`, left out with
    `noCookie: false`, and `h=<hash>` for unlisted videos

`parameters` adds query parameters per platform, in their order; `{id}` stands
for the video's id. When the reference sets "autoplay", `autoplay=1` and
`mute=1` (YouTube) or `muted=1` (Vimeo) are added, since browsers start only
muted videos. Other platforms give no address.

A content security policy of the frontend has to allow the player's host in
`frame-src`: `https://www.youtube-nocookie.com` (or `https://www.youtube.com`)
and `https://player.vimeo.com`. The preview images come from the frontend's own
files or its file host.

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
