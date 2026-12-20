# Proposal

## Why

A page's Fortlet parent is currently its TYPO3 parent page, whatever that page is. Folders and spacers are never published, so a page below a folder is sent with a parent the target does not have, and the target rejects it ("the parent of the page must be stored"). Folders are common in TYPO3 installations, for example to keep landing pages out of the menu, and TYPO3 itself leaves folders and spacers out of URLs: a page below a folder has the URL path of the folder's parent plus its own segment. Links to such pages are resolved to a path that contains the folder's slug, which does not exist on the target either.

Pages below other pages that are not published, such as shortcuts, backend sections or hidden pages, cannot get a parent on the target that keeps their URL path, because TYPO3 keeps those pages' segments in the URLs of the pages below them. Today they are sent and rejected; the editor gets the target's error instead of a reason.

## What Changes

- A page's Fortlet parent is the nearest ancestor that is **not a folder or spacer**, as in TYPO3's URLs. A page directly below a folder at the top of the site gets the root page as parent.
- Links to pages of the same site resolve to paths built by the same rule, so a link to a page below a folder points to the page's path on the target.
- A page is **not publishable** when a page between it and the root page is hidden, or is of a type that is not published other than folder and spacer (link, shortcut, mount point, backend section, recycler). The mapping names that page in its reason; publish actions are not offered for such pages, as for hidden pages.
- Folders and spacers are skipped whether they are hidden or not, since they do not appear in URLs.

Not part of this change: publishing shortcuts or backend sections as pages, so that the pages below them become publishable; checking whether the target of a link is publishable.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `page-mapping`: adds the requirement "Pages above a page"; "Page structure" defines the parent as the nearest ancestor that is not a folder or spacer.

## Impact

- `StructurePageMapper` (parent and publishability), `NotPublishable` (two reasons, with labels), `LinkResolver` (path of a page). The context menu and the publish buttons follow through `PageMapper::isPublishable()`.
- One rootline lookup per mapped or checked page.
- No database or configuration changes. Pages below folders could not be published so far, so no published page changes its parent.
