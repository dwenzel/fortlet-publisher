## Context

See proposal.md for the motivation. The Fortlet contract (fe-server change `composed-menus`) lets a page carry `navigation.menus`: lists of entries `{ page, title?, values? }` or `{ url, title, values? }`. For a rendered page, the server takes the list of the nearest page at or above it; an empty list is an empty menu. References are resolved by the server; a reference to a page it does not have is left out.

The extension already maps `pages.navigation` (`title`, `hidden`, `position`, `section`) with the property syntax of data, sends pages lifted out of folders as hidden from menus, and lets installations register converters and sources of shared documents by name.

In TYPO3, sites build these menus with TypoScript: a directory menu of a folder whose id is a constant (overridden per sub-site in its template, with a fallback when the sub-site's folder is empty), and a list menu of a few named pages. The extension does not evaluate TypoScript.

## Goals / Non-Goals

**Goals:**
- Lists configured in the mapping file, computed per page, with built-in sources for the two common cases (folder, named pages).
- Entries that match TYPO3's menus closely enough that the same pages appear in the same order with the same titles.

**Non-Goals:**
- Reading TypoScript constants. Where a site keeps folder ids in its templates, the installation supplies a converter that reads them (as it does for `section`).
- Republishing the carrying page automatically when a folder changes.
- Lists for other languages than the default language; the extension publishes the default language only.

## Decisions

### Lists are configured per name, computed per page
`pages.navigation.menus.<name>: { as: <source>, ...options }`. For every published page, each configured source computes a list or nothing. Which page carries a list therefore follows from the source's input: the folder property has a value only on pages that name a folder. Alternative: an option `on: root | section` on every list. Rejected: in practice the carrier is decided by where the setting lives (the site's settings for the root, a sub-site's own template for its start page), which only the property knows.

### Sources registered like converters
A source implements an interface with a name, a validation of its options and the computation of a list for a page; sources are autoconfigured services collected in a registry, as converters and shared document sources are. The built-in sources `folder` and `pages` are such services. Options that compute values (`folder`, an entry's `page`) are properties in the existing syntax, so every converter, including the installation's, can supply them.

### `siteSetting` computes a value on the root page only
A site setting applies to the whole site. If the converter returned it for every page, every page would carry the same list, which renders the same but makes every page depend on the folder. Restricting it to the root page puts the default list where the server looks for it last.

### Entries follow TYPO3's menu rules
The subpages of a folder are read in their sorting order, with the visibility TYPO3's menus apply at the time of publishing: not deleted, not hidden, within start and end time, without user group restriction, not kept out of menus (`nav_hide`), and not of the types folder, spacer, recycler or backend section.
- Shortcut: resolved as TYPO3 resolves it for a link (selected page, first subpage, parent page; following a chain of shortcuts). A random subpage or a target that cannot be resolved leaves the entry out. The entry names the target's Fortlet id and the shortcut's menu title, since TYPO3 shows the shortcut's title.
- Link page: an external address becomes `{ url, title }`; a link to a page of the site becomes a reference to that page with the link page's title; other link targets (files, e-mail) are left out.
- Any other page: `{ page: <Fortlet id> }` without a title; the server takes the page's own navigation title.
A referenced page need not be published yet: the server leaves out references it cannot resolve, so pages and lists can be published in any order.

### Entries are checked before sending
A list computed by any source is checked against the entry format (exactly one of `page` and `url`, a non-empty title for a link, `values` an object without the reserved names). A violation makes the page not publishable with a message naming the list and entry, as for other navigation values.

## Risks / Trade-offs

- [A folder changes but the carrying page is not republished] → The README states that the root page (or the sub-site's start page) must be published again after a change to a menu folder. The publication status of the carrying page does not show this.
- [Publication periods are evaluated at publishing time] → A page that becomes visible later appears in the list only after the carrying page is published again; the same holds for the page itself today.
- [Folder ids from installation converters] → The extension cannot check that a converter returns a page id; a value that is not a positive integer gives no entries, and the mapping check reports it for the root page.

## Migration Plan

None. Without `pages.navigation.menus` nothing changes. A site enables lists in its mapping file once its target supports composed menus, then publishes the pages that carry them.
