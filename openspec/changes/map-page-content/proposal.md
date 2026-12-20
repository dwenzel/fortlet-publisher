# Proposal

## Why

The extension publishes only the structure of a page: id, parent, name, slug, metadata and locale. A Fortlet target can render a page only when it receives the page's type, data and content. Which TYPO3 page types, content types and fields correspond to which Fortlet types and data properties differs between installations, so it has to be configuration supplied by the installing project.

## What Changes

- A site can name a **mapping file** in its site configuration. The file defines, in a format owned by this extension, which Fortlet page type a page gets, which Fortlet item type a content element gets, which columns feed which slots, and which fields become which data properties.
- A page of a site with a mapping is published with its **type, data and slots**. Its content elements become items embedded in the page's slots, in their order; content nested in other content elements (for example grid or container elements, inline child records) is mapped as well.
- Field values are converted by named **converters**: plain values, numbers, booleans, dates, lines, rich text, links, values from FlexForms, and related records. An installation can add its own converters.
- **Rich text** is published as markup; links to pages of the same site become paths on the Fortlet site, links to other sites and to files become public URLs, links that cannot be resolved are removed and their text is kept.
- Content that is hidden, time-restricted, restricted to user groups, or of a type without mapping is **not published**; the editor is told how many elements were left out and why.
- Before sending, the mapping is **checked against the target's type definitions**: a page whose type or slots the target does not define is not sent, and the editor gets a message naming the mismatch. A console command checks a site's mapping file and, optionally, its types against a target.
- The page tree and the publish buttons consider a page **edited** also when one of its content elements changed after the publication.
- Sites without a mapping file keep the structure-only mapping.

Not part of this change: independent records (for example news) as standalone items and selections, which follow in a second change; images and files, which wait for managed assets on the Fortlet server.

## Capabilities

### New Capabilities
- `content-mapping`: mapping file per site, page and item types, slots from columns and nested content, data from fields through converters, rich text and links, content that is left out, check against the target's types.

### Modified Capabilities
- `page-mapping`: the structure-only rule applies only to sites without a mapping file; with one, the page document carries type, data and slots.
- `page-tree-status`: adds a requirement that "edited since publication" also covers changes to the page's content elements.

## Impact

- New code under `Classes/Mapping/` (configuration loading and validation, page and content mapping, converters, link resolution), a console command, and a request for the target's types in the client.
- `PageStateResolver` takes the modification times of content elements into account.
- Configuration: a new key in the site configuration naming the mapping file; the file format is documented in the README.
- No database changes. Uses the Fortlet API as published on the server's main branch (`/api/v1/backend/pages`, `/api/v1/types`); no change to the server is needed.
