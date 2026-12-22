## Context

File addresses are made in one place, `FileAddresses::url(FileInterface, Site, ?Target)`, used by the image and file converters, `fileUrl` and `LinkResolver` (links to files in rich text and link fields). While a page or item is mapped, `FileUsageCollector` records the original files and reference fields used; the result travels as `FileUsage` with each document (`Publisher::publishPage/publishItem`, `SourcedEntry` in batches) and is stored with the publication for the status. `HttpTargetClient` sends JSON requests with a fixed timeout of 10 seconds. Shared documents are published by `SharedPublisher` through `publishShared`.

The server contract is the server change `deliver-assets`: `POST /api/v1/backend/files/missing` with `{"digests": [...]}` answers `{"missing": [...]}`; `PUT /api/v1/backend/files/<digest>` with the raw content and its media type answers 201 or 200, or 400 (mismatch), 413 (too large), 415 (type not allowed); a document naming a file the server does not hold is refused with 400 and a violation per missing file.

## Goals / Non-Goals

**Goals:**
- One switch per target; the mapping files and converters stay as they are.
- A file is read and hashed only when it changed, and uploaded only when the target lacks it.
- A failed upload is reported like any failed publication, with the file named.

**Non-Goals:**
- Files in data that does not pass through the publisher (answers of endpoints of other systems).
- Removing files from targets: the server removes unreferenced files itself.
- Uploading files ahead of publication, or a separate file run.

## Decisions

### `files` on the target, `external` by default
`Target` gains `files` (`external` or `upload`). The parser rejects other values, and, for `external`, a target whose site base has no host and that sets no `fileBaseUrl` (today such addresses stay paths). Default `external` keeps existing targets as they are. Alternative: a per-file or per-storage choice; not needed, and it would make the data of one target mixed without a reason an editor could see.

### Managed addresses made where addresses are made today
In upload mode `FileAddresses::url()` returns `/files/<digest>/<name>` and reports the file to the collector (`FileUsageCollector::upload()`), so every converter, link and an installation's own converters that use `FileAddresses` are covered without changes. The name is the original's base name with the extension of the content sent (`team.jpg` scaled to WebP gives `team.webp`), reduced to characters safe in a path. The content is the processed file for sizes and the original otherwise; it is read through the storage (`getForLocalProcessing(false)`), so storages that give absolute addresses are uploaded too. Files without a public address stay out (null), as today, so that files meant to be protected do not become public by switching a target.

`FileUsage` gains `uploads` (digest => file to upload: the `FileInterface`, its media type and size). It is kept in memory only and not stored with the publication; the stored file uids and fields stay as they are, so the status rules do not change.

### Digest cache
Digests are kept in a cache of the caching framework (`fortlet_publisher_digests`, database backend, no expiry), keyed by storage, identifier, size and modification time of the content sent. A replaced or reprocessed file has a new size, time or identifier and is hashed again. Alternative: `sys_file.sha1` as key; it covers originals only, not processed files.

### Upload before sending
A new `FileUploader` takes a target and the files of one or more documents:
1. `POST files/missing` with all digests (in chunks of 500);
2. `PUT files/<digest>` for each missing digest, with the content as a stream (no reading into memory) and the file's media type; uploads use their own, longer timeout (60 seconds, connect timeout as for other requests);
3. it returns per digest: uploaded, held, or a failure with the reason (status 400, 413, 415, unreadable, transport error).

`Publisher::publish()` calls it before `publishPage/publishItem` when the target uploads; if a file failed, it records the publication as failed with `Outcome::failed`/`rejected` and a message naming the files and reasons, and does not send. `Publisher::batch()` uploads the union of all entries' files once, sends the entries whose files are all there, and merges the failures of the others into the `BatchResult` at their indexes. `SharedPublisher` collects files while computing a document (the collector wraps the source) and uploads them the same way. Removals need no files.

Alternative: send first and upload on a 400 naming missing files; saves one request when nothing is missing, but sends every new document twice and mixes refusals of data with missing files.

### Messages
The failure message lists each failed file as `<name> (<first 12 digits of the digest>): <reason>`: refused as too large, refused as a type the target does not allow (with the media type), content does not match its digest, the file could not be read, or the request failed (with status and message). Like other outcome messages, which come from the target in English, it is stored with the publication and shown by the backend, the console and the reports of queue and scheduled runs; it is not translated. A 400 from the server for a document with missing files keeps its violations, which name the files.

### Online media
Files of online media (for example a video on a video platform, stored as a small file with the media id) are not content to upload; they keep the address of the platform, as for external targets.

## Risks / Trade-offs

- [Large files in a backend request] Publishing a page with a large video uploads it during the editor's request. → Streamed upload with its own timeout; the message says when it timed out, and "with subpages" and scheduled runs go through the queue.
- [Hashing cost] The first publication after the switch reads every file. → The cache makes later publications cheap; the README advises publishing large trees through the queue.
- [Data changes on switching] Switching a target to `upload` changes the addresses in every document, but the status does not show pages as edited. → README: republish the site with subpages after switching.
- [Processed files missing on disk] A processed file removed by "clear processed files" is processed again by TYPO3 when the size is computed, as today.
- [Retention on the server] Files uploaded for a document that then fails stay unreferenced and are removed after the server's retention period, which is intended.

## Migration Plan

1. Update the server of the target to a version with `deliver-assets`.
2. Set `files: upload` on the target, flush caches.
3. Republish the site to that target with subpages. Targets left on `external` are unchanged, except those whose addresses were paths (site base without host and no `fileBaseUrl`): they must set `fileBaseUrl`.

Rollback: remove `files: upload` and republish; uploaded files are removed by the server after its retention period.

## Open Questions

None.
