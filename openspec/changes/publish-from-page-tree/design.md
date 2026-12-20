# Design

## Context

The extension has a `TargetRegistry` (targets per site), `FortletIdGenerator`, `PublishPermission`, the `TargetClient` and a `Publisher` that calls the client and writes the publication record, plus `PublicationStatusService`. Nothing in the backend uses them yet. TYPO3 13.4 and 14 both provide the same APIs used here: context menu item providers (`AbstractProvider`, registered by autoconfiguration), `AfterPageTreeItemsPreparedEvent` with `StatusInformation`, backend AJAX routes and ES modules declared in `Configuration/JavaScriptModules.php` with the tag `backend.contextmenu`.

## Goals / Non-Goals

**Goals:**
- One request publishes or removes exactly one page on one target, synchronously, and answers with an outcome the editor can read.
- The page mapping is replaceable by the installation through the DI container, so the mapping change only has to provide another implementation.
- The page tree stays as fast as without the extension.

**Non-Goals:**
- No queue or background jobs; requests are short and per page.
- No publishing of subpages or of content items, no workspaces (only live records are read).
- No translations: only the default language is mapped.

## Decisions

### Page mapper interface
`PageMapper::map(int $pageUid): PageDocument` returns the document (array) plus the `RecordReference`, or throws `NotPublishable` with an editor-facing reason (a localisable label key plus arguments). Publishable page types are all except TYPO3's system and link types (3, 4, 6, 7, 199, 254, 255), so that page types added by an installation work without configuration (decided after the root page of a real installation turned out to have its own page type). The built-in `StructurePageMapper` reads the live default-language page row with the default restrictions removed except `deleted`, so that hidden pages can be recognised and reported. It resolves the site with `SiteFinder::getSiteByPageId`, takes the namespace from `TargetRegistry`, and derives ids with `FortletIdGenerator`. Root detection: the page uid equals the site's root page id. The slug is the last segment of the `slug` field. The locale is built from the default language's locale as `language-COUNTRY`.
`Configuration/Services.yaml` aliases `PageMapper` to `StructurePageMapper`; an installation (or the mapping change) overrides the alias.
*Alternative:* an event that lets listeners fill the document. Rejected for now: one replaceable service is simpler to reason about and to test, and the mapping change can still add events inside its mapper.

### No type in the built-in document
The built-in mapper omits `type`, `data` and `slots`; the server applies its default page type. This keeps type names (which belong to the installation) out of the extension.

### One AJAX route, one controller
Route `fortlet_publisher_page` (POST, fields `page`, `target`, `action` = `publish` | `remove`) handled by `PageActionController`. TYPO3 adds the backend AJAX token to routes from `TYPO3.settings.ajaxUrls`, which covers CSRF. The controller checks: backend user present, target belongs to the page's site and is usable, `PublishPermission::mayPublish`, and page readable (`BackendUtility::readPageAccess` with `Permission::PAGE_SHOW`). Refusals answer HTTP 403/400 with a message and never call the client. The answer is JSON `{success, title, message, violations[]}`; texts come from `locallang.xlf`. Outcome kinds map to fixed messages; the target's message and violations are appended (the client already removes the API key).
*Alternative:* one route per action. Rejected: same checks, same answer shape.

### Context menu provider
`PageContextMenuProvider` extends `AbstractProvider`, handles `pages` only, and builds a submenu "Fortlet" with "Publish to <label>" and "Remove from <label>" per permitted usable target. Items carry `data-callback-module="@dwenzel/fortlet-publisher/context-menu-actions"` and `data-target`. Whether the publish entry is shown uses the same publishability check as the mapper (`PageMapper::isPublishable`, cheap: doktype, hidden, site), so the menu and the request agree. The ES module posts to the route with `AjaxRequest`, shows `Notification.success/error`, and dispatches `typo3:pagetree:refresh`.
*Alternative:* flat entries without submenu. Rejected: with two targets the menu would grow by four entries.

### Tree status from records and `tstamp`
`PageTreeStatusListener` listens to `AfterPageTreeItemsPreparedEvent`, collects the uids of the items, loads their records for all targets in one query (`PublicationRepository::findForSources('pages', uids)`) and, only for pages with records, their modification time in a second query (the tree items do not carry `tstamp`), and adds one `StatusInformation` per page with records. State per target: failure if `failed_at` is set and later than or equal to `published_at` (or no `published_at`); edited if the page's `tstamp` is later than `published_at`; otherwise published. Severity: error > warning > info. Targets the user may not publish to are left out.
*Alternative:* the exact "changed" state by checksum, which needs mapping every visible page on every tree request. Rejected for the tree; the checksum-based status stays available to the publish action and later UIs. With structure-only mapping, `tstamp` covers every field that is sent.

### Dependency on cms-backend
`typo3/cms-backend` is required with the same constraint as `cms-core`. It is installed wherever a backend exists; declaring it makes the used classes explicit for PHPStan and Composer.

## Risks / Trade-offs

- [`tstamp` also changes for edits that do not affect the sent data] → The tree may say "edited" without a real difference; republishing is harmless. The mapping change can move the tree to checksums if needed.
- [Parent not on the target: the server rejects the page] → The editor sees the server's message; publishing subtrees comes with a later change.
- [Pages below a folder have the folder as parent, which is never published] → Such pages are rejected by the target. Recorded as a known limit of the built-in mapping; the mapping change decides how folders are skipped.
- [The tree event runs for every tree load] → At most two indexed queries per load, no mapping, no HTTP; a failure is logged and the tree loads without status.
- [Context menu JS differs between TYPO3 13 and 14] → Use only `@typo3/core/ajax/ajax-request.js`, `@typo3/backend/notification.js` and the `typo3:pagetree:refresh` event, which both versions provide; check manually in 13.4 and run the PHP tests on both.

## Migration Plan

Install the update; the database needs no change (the existing unique key on source table, uid and target serves the tree query). No configuration changes are needed; the context menu entries appear for sites with targets and editors with permission.
