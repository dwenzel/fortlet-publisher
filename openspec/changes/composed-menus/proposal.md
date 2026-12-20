## Why

Fortlet servers can now render menus that a site composes by its own rules: a footer or meta menu that lists the pages of a folder, a sub-site with a footer of its own, a menu of a few named pages with a flag each (fe-server change `composed-menus`). A page carries such lists in `navigation.menus`, and the server resolves them for the pages below it. In TYPO3 these menus come from folders and settings the server cannot see, so the extension has to compute the lists and send them with the pages that carry them.

## What Changes

- The mapping file can configure `pages.navigation.menus`: per list name a source (`as`) with its options. A page carries a list when the source computes one for it; otherwise it carries none and the server uses the list of a page above it.
- Built-in source `folder`: the visible subpages of a folder page whose id a property computes (`folder`), in their order. Option `whenEmpty`: `empty` sends an empty list (an empty menu), `inherit` sends no list (the menu of the page above applies).
- Built-in source `pages`: a fixed list of pages, each id computed by a property, each with optional `values` for the template (such as a flag).
- Entries follow TYPO3's menus: pages that are hidden, kept out of menus, outside their publication period or restricted to user groups are left out; folders and spacers are skipped; a shortcut is sent as its target page with the shortcut's own title; a link page is sent as its address with its title; every other page as a reference to its Fortlet id.
- Built-in converter `siteSetting`: a value from the site settings, computed for the site's root page only, so a list configured from a site setting is carried by the root page.
- An installation can register further list sources, as it registers converters.
- `fortlet:mapping:check` checks the `menus` configuration. The README explains that a change in a folder reaches the target when the page carrying the list is published again.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `page-navigation`: menu lists computed per page from the mapping file, the built-in sources `folder` and `pages`, the entry rules, sources of the installation.
- `content-mapping`: the built-in converter `siteSetting`.

## Impact

- Mapping parser and configuration (`pages.navigation.menus`), the page mapper (navigation), a registry of list sources, the two built-in sources and the converter.
- Published data: pages gain `navigation.menus`; only lists the mapping configures are sent, so targets without composed menus keep working as long as the mapping does not configure them. Sending lists needs a Fortlet server with composed menus.
- No change to the client, the publication status or the backend.
