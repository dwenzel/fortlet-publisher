# Design

## Context

Fortlet 0.13.0 accepts `cache: { maxAge }` on pages (0.15.0 also on redirect pages) and turns it into `Cache-Control: public, max-age=<n>`; `0` and a missing value give `no-cache` unless the operator configured a default (`CLIENT_CACHE_PAGE_MAX_AGE`). Pages are revalidated with an entity tag either way, so `no-cache` costs one short request per visit and always shows the current publication. A lifetime saves that request but cannot be recalled. What a visitor holds is the rendered page: also its menus, shared header and footer, and lists the template set fills at delivery. A lifetime on a page therefore also delays changes on other pages.

TYPO3 has two inputs: the page field `cache_timeout` (0 = default) and the TypoScript `config.cache_period` (default 86400), which TYPO3 sends to browsers only with `config.sendCacheHeaders`. The publisher maps pages without a frontend request, also from the command line, so it has no TypoScript setup.

## Goals / Non-Goals

**Goals:** a site can give page types, single pages and individual pages a lifetime; nothing changes for installations that do nothing; a target can refuse lifetimes.

**Non-Goals:** lifetimes for shared caches (`s-maxage`), views, or uploaded files; reading TypoScript; recalling copies.

## Decisions

1. **Opt-in, no default lifetime.** Without configuration, no `cache` is sent and the operator's default applies. Alternative rejected: `cache_timeout`, else `config.cache_period` (86400). It changes every page at once for editors, needs TypoScript the command-line paths do not have, and a one-day copy cannot be undone.
2. **Mapping file per entry.** `cache` sits next to `type`, `data` and `slots` on page entries (`pages.default`, `pages.types.*`, `pages.single.*`), parsed into `TypeMapping`/`SinglePageMapping` as `?int $maxAge`. The type entry chooses the lifetime, because what a page holds (lists, plugins, selections) follows from its type. `maxAge: 0` lets a site force `no-cache` for pages that must change at once, also when an operator set a longer default.
3. **Page record over mapping.** `cache_timeout` > 0 is an editor's choice for one page and wins. TYPO3's field offers values up to one month; values above 31536000 are capped. A value of 0 is "not set", not "no cache", as in TYPO3, so the page field cannot force 0; that is the mapping file's job.
4. **Per-target switch `pageLifetimes`.** A boolean on the target entry; the page mapper leaves `cache` out when it maps for that target (every publishing path passes its target), so the checksum and the recorded document match what the target got. Alternative considered: a site setting choosing modes (`none | own | site`). Not taken now; the mapping file expresses the same per type, and a mode for `config.cache_period` can follow if needed.
5. **Redirect pages** take only `cache_timeout`; they have no mapping entry.
6. **No re-marking.** A changed `cache` in the mapping file does not make pages "edited", as with other mapping changes; the documentation names the way to republish a type's pages (Publish module filter or subtree job).

## Risks / Trade-offs

- A long lifetime on a page with menus keeps old menus in browsers → the documentation recommends short lifetimes (minutes to hours) and 0 for overviews and pages with selections or plugins.
- An operator default greater than 0 still applies to pages without `cache` → mapped as before; a site that needs `no-cache` sets `maxAge: 0` on `pages.default`.
- Targets older than 0.13.0 refuse `cache` as an unknown property → `pageLifetimes: false` for such a target, named in the documentation.

## Migration Plan

Nothing to do: without `cache` entries and page lifetimes, documents are unchanged. Pages that already have a `cache_timeout` start sending it with their next publication; the changelog names this.

## Open Questions

None.
