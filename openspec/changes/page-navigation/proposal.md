# Proposal

## Why

Fortlet servers can now render menus and breadcrumbs from the page tree they store (Fortlet API, `PageNavigation` in `spec/feServerAPI.yaml` of the server repository). For that, each page needs a menu title, a flag that keeps it out of menus, its order among its siblings, and a flag that marks the start of a section of the site. The extension sends none of this yet, so menus on the target show every page, in the order the pages were first published, under their full titles.

## What Changes

- The mapping file gets an optional `pages.navigation` with the properties `title`, `hidden`, `position` and `section`. Each is computed like a data property: from a field of the page by a converter, or by a converter that reads no field. Only the properties given are sent; without `pages.navigation`, no navigation is sent, so targets without menu support keep working.
- The values are checked before sending: `title` is sent only when it is not empty, `hidden` and `section` must be booleans, `position` an integer. Another value makes the page not publishable, naming the property and the value's kind.
- A page whose parent on the target is not its parent in TYPO3, because a folder or spacer lies between them, is sent as hidden from menus. TYPO3's menus do not descend into folders and spacers, so such pages are not in the menus of the page above.
- Which pages start a section is site-specific; an installation provides it by registering a converter, as it can for data properties.
- The console check and the README describe `pages.navigation`.

## Capabilities

### New Capabilities
- `page-navigation`: the navigation of a published page (menu title, hidden from menus, position among siblings, start of a section), how the mapping file configures it, and how values are checked.

### Modified Capabilities
<!-- none: the page structure and content mapping requirements stay as they are -->

## Impact

- `MappingParser`, `MappingConfiguration`: a new optional key `pages.navigation` with four known properties.
- `ConfiguredPageMapper`: computes the navigation through `DataMapper` and adds it to the document; `PageChain` tells whether folders or spacers were skipped.
- Tests and fixtures for the parser and the mapper; README section on navigation.
- Requires a target whose Fortlet server accepts `navigation` on pages. An older server rejects such a page with 400; the mapping file decides whether it is sent.
