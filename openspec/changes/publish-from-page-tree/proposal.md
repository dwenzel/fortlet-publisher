# Proposal

## Why

Targets, ids, the client and the publication record exist, but an editor cannot use any of it: nothing in the backend publishes a page or shows whether a page is published. The page tree is where editors work with pages, so it is the first place to offer publishing. The mapping of page content is a separate change that is not ready yet; publishing from the tree should not wait for it.

## What Changes

- The context menu of a page in the page tree offers, per target the editor may publish to, "Publish to <target>" and "Remove from <target>". Pages outside a site with usable targets get no entries.
- Choosing an entry publishes or removes this one page (no subpages) on that target, through the existing client and publication record, and shows the outcome as a notification. Validation errors from the target are shown with their messages.
- The page tree shows per page and target whether the page is published there, edited since its last publication, or whether the last attempt failed.
- Page data comes from a page mapper behind an interface. This change brings a built-in mapper that sends only the page structure: id, parent, name, slug, root flag, title and description as metadata, and the site's locale on the root page. The page type is left to the target's default; no content is sent. The mapping change replaces the built-in mapper.
- Only pages that can be shown as pages are published: every page type except links, shortcuts, mount points, backend sections, spacers, folders and recycler pages, in the default language, not hidden, not deleted. Page types an installation adds are publishable without configuration. Other pages get no publish entry.

## Capabilities

### New Capabilities
- `manual-publishing`: publishing and removing a single page from the backend page tree: which entries the context menu offers, permission checks, the request, and the feedback to the editor.
- `page-tree-status`: the publication status of pages per target, shown in the page tree.
- `page-mapping`: how a TYPO3 page becomes a Fortlet page document: the mapper interface, which pages are publishable, and the built-in structure-only mapping.

### Modified Capabilities

None. The existing permission, client and record requirements are used as they are.

## Impact

- New code: context menu item provider, AJAX route and controller, an ES module for the menu actions, an event listener for the page tree, the page mapper interface and the built-in mapper.
- New files: `Configuration/Backend/AjaxRoutes.php`, `Configuration/JavaScriptModules.php`, `Resources/Public/JavaScript/`, `Resources/Private/Language/locallang.xlf`.
- New dependency: `typo3/cms-backend` (already present in every installation with a backend, now declared).
- Fortlet API 1.0.0 is used as it is: page PUT/POST and DELETE. A page whose parent is not on the target is rejected by the server; the editor sees that message.
- The edit form, publishing subpages or content items, and a publishing module are not part of this change.
