# Proposal

## Why

Today a target receives files only as addresses on the CMS's file host, so visitors of a Fortlet site load images and documents from the CMS, and a target that cannot reach the CMS needs a workaround on the server. Fortlet servers can now store and deliver files themselves (server change `deliver-assets`: files under their SHA-256 digest, uploaded by the source before the documents that name them). The publisher should be able to use that, while targets that keep using a file host keep working.

## What Changes

- New target key `files` with the values `external` (default) and `upload`.
  - `external`: as today, files are published as absolute addresses on the file host (`fileBaseUrl`, else the site's base). **BREAKING**: an address can no longer stay a path; a target whose files cannot get an absolute address (no `fileBaseUrl`, site base without a host) is not usable, with the reason.
  - `upload`: every file the data names is uploaded to the target and published as `/files/<digest>/<name>`. This covers the sizes the publisher scales, originals (downloads, `fileUrl`, links to files in rich text and link fields) and files that are not scaled, such as SVG. Files on storages that give absolute addresses are uploaded as well. Files that are not public stay out of the data, as today.
- Uploads happen with each publication, before the document is sent: the publisher asks the target which of the document's files it lacks and uploads those. This applies to single pages and items, batches (with subpages, queue, scheduled runs) and shared documents.
- A file that cannot be uploaded (unreadable, refused by the target as too large or of a type it does not allow, transport error) prevents sending the documents that name it. They are recorded as failed, and the message names the file and the reason. In a batch, the other entries are sent.
- The digests of files are kept, so that a file is read and hashed again only when it changed.
- README: file delivery per target, migration from a file host to uploads.

Not part of this change: the server side (server change `deliver-assets`), and the removal of the server's provisional file redirects, which is proposed in the server repository.

## Capabilities

### New Capabilities

- `file-upload`: uploading the files of a publication to targets that store files, the addresses those files get in the data, and how failures are reported.

### Modified Capabilities

- `publishing-targets`: the base address for files becomes one of two ways a target receives files; the target key `files`; absolute addresses are required for external files.
- `image-data`: addresses of images and files follow the target's way of receiving files.

## Impact

- Configuration: `Target`, `TargetConfigurationParser` (key `files`, check for absolute addresses).
- Mapping: `FileAddresses` (managed addresses and recording the files used), `FileUsageCollector`/`FileUsage` (files to upload per document).
- Client: `TargetClient`/`HttpTargetClient` (missing files, upload).
- Publication: `Publisher` (single, batch), `SharedPublisher`, the backend and console paths that use them; messages and labels for failed uploads.
- A cache for file digests.
- Requires a Fortlet server with the `deliver-assets` change for targets with `files: upload`.
