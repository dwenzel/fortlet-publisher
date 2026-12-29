# Proposal

## Why

Shortcut pages are never published, and a page can only be published when the pages above it are on the target. So every page below a shortcut stays off the target, although TYPO3 gives it an address below the shortcut's slug, for example a detail page below a section page that is a shortcut to its first subpage. Sites use such sections often; on a target their pages are missing, and links to them lead nowhere.

## What Changes

- A shortcut page becomes publishable as a **redirect page**: the publisher sends it with its id, parent, slug, name and navigation, and instead of a type, data and slots it names the page it leads to. The target answers the shortcut's address with a temporary redirect to that page's address, as TYPO3 answers a shortcut, and the shortcut can be the parent of the pages below it.
- The page a shortcut leads to is determined as in TYPO3 and as the menu lists already do: the selected page, the first subpage, the parent page, following shortcuts to shortcuts. A random subpage is not possible on a target; that mode leads to the first subpage. A shortcut whose target cannot be determined, or whose target is not a page of the same site, is not publishable, with the reason.
- The redirect names the target page by its Fortlet id, so the target follows the page when it moves, and answers the shortcut's address with 404 while the page it leads to is not on the target.
- Pages below a shortcut are publishable once the shortcut is on the target. The dialog for pages above that are not on the target offers the shortcut like any other page above.
- Translations of a shortcut are published as redirect pages to the translation of the page it leads to, in the same language. Since a shortcut's translation is then publishable, it becomes the parent of the translations below it under the existing rules for the place of a translation.
- The publishing module, the page tree status and the publish buttons treat shortcuts as publishable pages instead of structure rows.
- Link pages, mount points, folders and spacers stay as they are.
- Documentation: which pages are published, shortcuts as redirects, the server version needed.

Not part of this change: the redirect page in the Fortlet contract, which is proposed in the server repository (server change `redirect-pages`).

## Capabilities

### New Capabilities

- `shortcut-pages`: how a shortcut page is published as a redirect page: which page it leads to, how the redirect is sent, translations, and when a shortcut is not publishable.

### Modified Capabilities

- `page-mapping`: shortcuts are no longer refused as a page type, and a shortcut above a page no longer blocks it.
- `publishing-module`: shortcuts are no longer dimmed structure rows but publishable rows with state and actions.

## Impact

- Mapping: `PageChain` (shortcuts leave the types that are not published and the blocking types), `StructurePageMapper` (redirect document for shortcuts, default and translated), a shortcut target resolver shared with `MenuEntries`.
- Publication: `Publisher` and batches send redirect pages like pages, without content mapping, items or files; usage records stay empty for them.
- Backend: page tree status, module rows, publish buttons and the depth dialog for shortcuts.
- Check: `fortlet:mapping:check` needs no mapping entry for shortcuts.
- Requires a Fortlet server with the `redirect-pages` change; a target without it refuses the document, and the publication is recorded as failed with the target's reason.
