# file-upload Specification

## Purpose

Defines how files are uploaded to targets that store them: the managed addresses the data names them by, uploading the files a document lacks before the document, how failed uploads are reported, and when digests are computed.

## Requirements

### Requirement: Managed addresses of files
For a target that sets `files: upload`, every file the published data names SHALL be given as `/files/<digest>/<name>`: the SHA-256 of the content sent, in 64 lowercase hexadecimal digits, and the original file's name with the extension of the content sent. This SHALL apply to scaled sizes, originals and files that are not scaled, whatever address the storage gives. Files without a public address SHALL be left out as for other targets.

#### Scenario: Scaled image
- **GIVEN** the target `preview` sets `files: upload` and an image "team.jpg" is scaled to the size `m` as a WebP file
- **WHEN** a page with the image is published to `preview`
- **THEN** the size `m` is given as `/files/<digest of the WebP file>/team.webp`

#### Scenario: Link to a file in a text
- **GIVEN** the target `preview` sets `files: upload` and a text links to the file "report.pdf"
- **WHEN** the text is published to `preview`
- **THEN** the link points to `/files/<digest of report.pdf>/report.pdf`

#### Scenario: Online video
- **GIVEN** the target `preview` sets `files: upload` and an element references a video on a video platform
- **WHEN** the element is published to `preview`
- **THEN** the video keeps the address of the platform and nothing is uploaded for it

#### Scenario: Same file, other target
- **GIVEN** the target `preview` sets `files: upload` and the target `production` does not set `files`
- **WHEN** a page with an image is published to both
- **THEN** `preview` receives managed addresses and `production` absolute addresses on its file host

### Requirement: Files are uploaded before the document
Before a page, item or shared document is sent to a target that sets `files: upload`, the publisher SHALL ask the target which of the document's files it lacks, SHALL upload those with their content and media type, and SHALL send the document only after all were accepted. Files the target holds SHALL NOT be uploaded again. This SHALL apply to single publications, batches and shared documents.

#### Scenario: New image on a page
- **GIVEN** a page names three files and the target holds two of them
- **WHEN** the page is published
- **THEN** the publisher uploads the third file and then sends the page

#### Scenario: Nothing to upload
- **GIVEN** the target holds every file a page names
- **WHEN** the page is published again
- **THEN** no file is uploaded and the page is sent

#### Scenario: Batch with shared files
- **GIVEN** a batch of five pages that name the same new image
- **WHEN** the batch is sent
- **THEN** the image is uploaded once before the batch

### Requirement: Failed uploads
If a file a document names cannot be uploaded, the publisher SHALL NOT send that document, SHALL record its publication as failed, and SHALL report a message naming the file and the reason (refused as too large or of a type not allowed, content mismatch, unreadable, request failed). In a batch, the other entries SHALL still be sent. A document the target refuses for a missing file SHALL be reported with the file named.

#### Scenario: File too large
- **GIVEN** a page names a video the target refuses as too large
- **WHEN** the page is published
- **THEN** the page is not sent, its publication is recorded as failed, and the message names the video and says that the target refused it as too large

#### Scenario: Batch with one failed file
- **GIVEN** a batch of three pages, one of which names a file the target refuses
- **WHEN** the batch is sent
- **THEN** the two other pages are published and the third is recorded as failed with the file named

### Requirement: Digests are computed once per content
The publisher SHALL compute the digest of a file again only when the file's content may have changed (its size or modification time changed, or it was replaced), not on every publication.

#### Scenario: Republishing a page
- **GIVEN** a page with a large video was published to a target that sets `files: upload`
- **WHEN** the page is published again and the video did not change
- **THEN** the video's digest is not computed again
