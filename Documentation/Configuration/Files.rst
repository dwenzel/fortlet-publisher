..  _target-files-page:

===================
Files on the target
===================

Published data names files by their address: images in their sizes, documents
and links to files. A target receives them in one of two ways.

..  _files-external:

External files
==============

With `files: external`, the default, addresses are absolute addresses on a file
host, and visitors load the files from there. Addresses are completed with
:confval:`fileBaseUrl <target-fileBaseUrl>`. Addresses a storage gives as
absolute, for example a storage on a content delivery host, are sent unchanged.

..  _files-upload:

Uploaded files
==============

With `files: upload`, the files are uploaded to the Fortlet server, which stores
and delivers them. Visitors then need no access to the CMS.

..  code-block:: yaml
    :caption: config/sites/example/config.yaml (excerpt)

    fortletTargets:
      - identifier: preview
        label: Preview
        baseUrl: 'https://preview.example.org'
        apiKey: '%env(FORTLET_PREVIEW_KEY)%'
        files: upload

The data names each file as `/files/<digest>/<name>`: the SHA-256 of the content
sent, and the original's name with the extension of that content, for example
`/files/3f1c…/team.webp` for a scaled size of :file:`team.jpg`.

*   Scaled sizes, originals, SVG files and files on storages with absolute
    addresses are uploaded alike.
*   Files without a public address are left out, as for external files.
*   Online media, such as videos on a platform, keep the platform's address.

This requires a Fortlet server that stores files. See `Fortlet: images and other
files <https://dwenzel.github.io/fe-server/operators/files>`__ for its storage,
size limit and allowed types.

..  _files-upload-process:

When files are uploaded
-----------------------

Before a page, item or shared document is sent, the extension asks the target
which of its files are missing and uploads those. A batch asks once for all its
entries. Uploads have a time limit of 60 seconds per file.

If a file cannot be uploaded, the documents that name it are not sent and count
as failed. The message names the file and the reason. The other entries of a
batch are sent.

The digest of a file is kept in the cache `fortlet_publisher_digests` and
computed again only when the file changed. After flushing the caches, the first
publication reads every file again.

..  _files-switch:

Change a target from external to uploaded files
===============================================

#.  Update the Fortlet server to a version that stores files.
#.  Set `files: upload` for the target and flush the caches.
#.  Publish the site again with all subpages.

The pages do not show as edited, because only the addresses change. The server
removes files no document refers to any more after its retention period.
