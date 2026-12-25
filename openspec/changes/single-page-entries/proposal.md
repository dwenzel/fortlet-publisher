## Why

The mapping chooses a page's Fortlet type only by its TYPO3 page type (`pages.types`, else `pages.default`). Some pages have a role of their own without a page type of their own: a search page, a sitemap or a contact page is usually a standard page like hundreds of others. Today such a page cannot get a Fortlet type, data or slots of its own: a search page cannot become a results page of the target. A site usually names such pages already, in a site setting (for example `search.pageId: 14`), so that templates and plugins find them.

## What Changes

- A new section `pages.single` in the mapping file: entries, under names of the installation, that each name one page, by a site setting (`setting: search.pageId`) or by its id (`page: 14`), and give it a page type, data and slots in the same form as the entries of `pages.types`.
- The entry applies to the named page and to its translations. It takes precedence over the entry of the page's type and over `pages.default`.
- A setting that is not set, or names no page of the site, makes the entry apply to no page; the mapping stays valid. The mapping check names such entries.
- The check against the target's types and the console check include the page types, slots and items of these entries.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `content-mapping`: page entries for single pages, chosen before the entries by page type.

## Impact

- `MappingParser`, `MappingConfiguration`, `ConfiguredPageMapper` (choice of the entry), `TypeCheck` (mapping problems), `CheckMappingCommand`.
- Unit tests of the parser, functional tests of the mapper and the command.
- `Documentation/Mapping/PagesAndContent.rst`, `CHANGELOG.md`.
- No change for mapping files without `pages.single`.
