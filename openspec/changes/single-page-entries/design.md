## Context

`ConfiguredPageMapper::typeMapping()` picks the entry of a page with `MappingConfiguration::forPageType()`, by the page's `doktype`. The mapping is read per site; the mapper knows the site of the page. Site settings are read as the converter `siteSetting` does (`$site->getSettings()->get(...)`). Translations name their default page in `l10n_parent`; `LanguageChain::defaultUid()` gives it.

## Goals / Non-Goals

**Goals:**
- Give single pages a type, data and slots of their own, named in a way that keeps installation details in the mapping file and site settings.
- Keep mapping files without `pages.single` working unchanged.

**Non-Goals:**
- Choosing entries by other conditions (backend layout, fields, position in the tree).
- TypoScript constants as a source: they depend on the page's template records; site settings are the place TYPO3 13 and later give for such values. An installation that keeps the id in a constant can add a site setting.

## Decisions

- **Section `pages.single`, keyed by names of the installation.** The names appear in problems and in the check, like the keys of `pages.types`. Alternative: a list without names; problems would then point to positions only.
- **`setting` or `page`.** A setting keeps ids out of the mapping file and follows the site's own configuration; `page` covers sites without such a setting and tests. Exactly one is required, so an entry always names its page in one way.
- **Resolved when a page is mapped, not when the file is parsed.** Settings belong to the site; the parsed mapping file stays the same for every site that uses it. `MappingConfiguration` gets the entries with their selector; the mapper compares the default uid of the page with the uid the selector gives for the page's site.
- **Precedence over `pages.types` and `pages.default`.** A named page is more specific than its page type.
- **A setting that names no page is not an error of the file.** The same file may serve sites where the page does not exist. The console check reports it, so that a typo in the setting's name is found.
- **Two entries that name the same page:** the first in the file wins, and the console check reports the second. Reading order is the order of the YAML map.

## Risks / Trade-offs

- [A page named by a single entry changes its type when the setting changes] → the next publication sends the new type; the scheduled run treats it like other edits. Documented in the manual.
- [Pages with a single entry become the parent of pages that rely on their old type] → none: the type of a page does not affect its children's mapping.
