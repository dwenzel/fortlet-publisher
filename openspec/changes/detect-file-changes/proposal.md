# Proposal

## Why

Published pages now carry image data and file links. An editor can change an image without saving the page or its content:
- crop it again or override its alternative text in the file reference;
- change the metadata in the file list;
- replace, rename or move the file.

The page tree keeps showing such pages as published, so the change does not go live unless the editor remembers which pages use the file.

## What Changes

- When a page is published to a target, the files it used and the file reference fields it read are recorded with the publication. This covers:
  - image fields of the page, its content and other records the mapping publishes with it;
  - file links in rich text and link fields;
  - data mapped from other records, such as a section's root page.
- A page counts as edited on a target when one of these changed after its publication:
  - a reference of a recorded field was added, changed or deleted;
  - the default-language metadata of a recorded file changed;
  - a recorded file was replaced, renamed, moved, changed or removed.
- The status is computed by queries when it is shown. It needs no hooks or event listeners, and it does not change the edit times of pages or content.
- Pages are only marked as edited. Nothing is republished or queued automatically; editors still decide when a change goes live.
- Translations of file metadata do not count.
- Pages published before this change have no recorded files. Their files are tracked from their next publication.

## Capabilities

### New Capabilities
- `file-changes`: which files and reference fields a publication used, and which changes to them count.

### Modified Capabilities
- `page-tree-status`: "What counts as edited" includes changes to the files a publication used.

## Impact

- New table for the files and reference fields of each publication; it is cleared with the publication.
- `PageDocument` carries the files and fields used. They are collected while mapping: `ImageReferences` reports the reference fields, `FileAddresses` the files. This also works for an installation's own converters that map with the extension's converters.
- `Publisher` and `PublicationRepository` store them on success, and also when a queued page was unchanged and not sent.
- `PageStateResolver::modificationTimes` adds the newest change of the recorded files and fields. This affects the page tree, the Publish button and the context menu.
- An installation's own `PageMapper` that does not use the extension's converters records no files. Its pages behave as before.
