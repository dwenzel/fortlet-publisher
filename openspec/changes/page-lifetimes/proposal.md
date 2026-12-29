# Proposal

## Why

Fortlet servers (0.13.0 and later) accept a lifetime per page, `cache: { maxAge }`, and send it to browsers as `Cache-Control: public, max-age`. Without it a page gets the operator's default, which is `no-cache` unless configured, so every visit revalidates. The publisher sends no lifetime today, so a site cannot let browsers keep pages that change rarely. A lifetime cannot be recalled: a visitor keeps the copy until it ends, also after the page is published again, and the copy holds what the server rendered into it at that time (menus, shared header and footer, teaser lists that pick pages at delivery). So the choice of which pages get one, and how long, belongs to the site, not to a default in the publisher.

## What Changes

- **Recommended:** lifetimes are opt-in and come from two places:
  - the mapping file: an entry of `pages.default`, `pages.types` or `pages.single` MAY set `cache: { maxAge: <seconds> }` (0 to 31536000), so a page type or a single page (for example an overview whose lists must change at once: `maxAge: 0`) gets a lifetime chosen by the installation;
  - the page record: a page whose own TYPO3 cache lifetime (`cache_timeout`) is set sends that value, also over the mapping file's value, since it is the editor's choice for that page.
  - A page with neither sends no `cache`, so the server's default applies, as today.
- A target entry MAY set `pageLifetimes: false`, so that pages are sent to it without `cache`, for example a preview target whose pages must always be current.
- Shortcuts (redirect pages) send their own `cache_timeout` if set, else nothing; they have no mapping entry.
- `fortlet:mapping:check` validates `cache` (an object with a whole `maxAge` from 0 to 31536000).
- A changed lifetime reaches the target with the next publication of the page; it does not mark pages as edited. The documentation says how to republish the affected pages.
- Documentation: lifetimes in the mapping reference, the editors' note on `cache_timeout`, the target key, and the warning that a lifetime cannot be recalled.

### Options considered

1. **Recommended (above):** opt-in by page type, single page and page record; nothing sent otherwise.
2. **The page's `cache_timeout`, else the site's `config.cache_period` (TYPO3 default 86400):** matches what TYPO3 sends with `config.sendCacheHeaders`, but gives every page a lifetime at once, which editors notice as changes that do not show, and which cannot be undone for visitors who already hold a page. It also needs the TypoScript setup of each page in the publisher, which the command-line paths (queue, scheduler) do not have.
3. **Only the page's `cache_timeout`:** simple and opt-in, but cannot give a page type a lifetime or force 0, since in TYPO3 a `cache_timeout` of 0 means "default". TYPO3 13 has no per-page "no cache" field to use as an opt-out.
4. **A site setting choosing between 1 to 3 (`fortletPageLifetimes: none | own | site`):** flexible, but adds a mode for behaviour that the mapping file already expresses per type; can follow if an installation needs option 2.
5. **Always send 0 by default:** the same as the server's default today, but it would override an operator default greater than 0, which an operator may have chosen on purpose.

Not part of this change: lifetimes for shared caches (`s-maxage`, an operator setting of the server), lifetimes of views (set in the template set), and clearing browser copies (not possible).

## Capabilities

### New Capabilities

- `page-lifetimes`: which lifetime a page is sent with, where it comes from (mapping entry, page record), its range, and when no lifetime is sent.

### Modified Capabilities

- `publishing-targets`: the target key `pageLifetimes`.

## Impact

- Mapping: `MappingParser`/`TypeMapping` (option `cache` on page entries), `ConfiguredPageMapper` and `StructurePageMapper` (add `cache` to page and redirect documents; read `cache_timeout`), `SinglePages`.
- Configuration: `Target`, `TargetConfigurationParser` (key `pageLifetimes`).
- Check: `fortlet:mapping:check` validates `cache`.
- Publication: the target's flag decides whether `cache` stays in the document sent.
- Requires Fortlet 0.13.0 or later on targets that receive lifetimes; 0.15.0 for redirect pages.
