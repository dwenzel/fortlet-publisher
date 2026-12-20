## Context

The Fortlet server builds menus and breadcrumbs from its stored page tree. A page may carry `navigation: { title, hidden, position, section }`; unknown properties are rejected with 400. A tree leaves out pages with `hidden` and the pages below them; siblings are ordered by `position`, and pages without one follow in the order they were first stored. Menus can start at the section of the current page: the nearest page at or above it with `section`, else the root.

In TYPO3 the matching values are core page fields (`nav_title`, `nav_hide`, `sorting`) for three of the four. What starts a section is not a page field in general: a site may mark sub-sites through its own configuration. The extension already maps data properties from fields by converters and lets installations register converters.

## Goals / Non-Goals

**Goals:**
- Send the four navigation values, configured in the mapping file with the same property syntax as data.
- Keep targets without menu support working: send nothing unless the mapping asks for it.
- Keep pages that TYPO3's menus do not reach out of the target's menus.

**Non-Goals:**
- Menus composed from pages elsewhere in the tree (footer or meta menus from folders), shortcuts and external links as menu entries, the language switch. The server leaves these out of its menus for now.
- Republishing siblings when a page is moved. See Risks.

## Decisions

### Navigation is configured like data

`pages.navigation` holds the four properties as property mappings, parsed by the same code as `data` and computed by `DataMapper` on the page record. This reuses field access, converters, options and their validation, and lets an installation supply `section` through its own converter without anything site-specific in the extension. A typical configuration:

```yaml
pages:
  navigation:
    title: nav_title
    hidden: { field: nav_hide, as: boolean }
    position: { field: sorting, as: integer }
    section: { as: subSite }     # registered by the installation
```

Built-in defaults for `title`, `hidden` and `position` were considered: they would send `navigation` to targets that may not accept it, and the defaults are one line each in the mapping file.

### Values are checked after mapping

Converters may return any kind of value, so the mapper checks the result against the server's schema: `title` a string (an empty one is left out, as for data), `hidden` and `section` booleans, `position` an integer. A mismatch raises `NotPublishable` with a new reason that names the property and the kind of value. Checking before sending gives the editor a message in their language instead of the server's 400.

### Lifted pages are hidden from menus

`PageChain` already knows when folders or spacers were skipped to find the parent. Such a page is sent with `hidden` true. TYPO3's menus do not descend into folders and spacers, so the page is not in the menu of the page above; on the target it would otherwise appear there. A section page that is lifted (a sub-site kept in a folder) is still the start of its own menus. The Fortlet server, as of the version that added menus, lists the children of a tree's start page whatever that page's own `hidden` flag says, and a breadcrumb lists hidden pages. A tree from the root leaves the lifted page and its subtree out, as TYPO3's menus do.

### Position is the sorting value

`position` is the page's `sorting` value, not its index among siblings. The value does not change when another sibling is published, added or removed, so publishing one page does not shift the others.

## Risks / Trade-offs

- [Moving a page] → TYPO3 changes the moved page's sorting and may renumber its siblings without changing their modification time. The target then orders the moved page by its new value among old ones. Republishing the siblings fixes the order. A later change could mark siblings as edited when their sorting differs from the published value.
- [Older target] → A Fortlet server without menu support rejects pages with `navigation` (400). The mapping file decides whether it is sent; the README states the required server version.
- [Hidden pages' children] → No menu can list the children of a hidden page while leaving that page out, except one that starts at it. For pages lifted out of folders this matches TYPO3.

## Migration Plan

None. Existing mapping files without `pages.navigation` publish as before.
