# Design

## Context

See proposal.md for the motivation. Current state:

- `RecordVisibility` already leaves out content elements and related records before their start or after their end time (reason "scheduled"). The time comes from the TYPO3 context's date aspect.
- `StructurePageMapper` refuses hidden pages, and through `PageChainReader` / `PageChain::blocking()` pages below a hidden page or a page of an unpublished type. Neither looks at `starttime` / `endtime`.
- `tx_fortletpublisher_publication` holds one record per source record and target. A record may exist without a successful publication (`published_at` 0, only a failure), and the status service already treats it as not published.
- The target client sends single requests. The Fortlet API 1.0.0 offers `POST /api/v1/backend/batch`, which applies entries one by one and orders them by their dependencies within the batch.
- Only manual publishing exists; nothing runs without an editor.

## Goals / Non-Goals

**Goals:**
- The page checks and the scheduled run use one notion of "inside the time window", the one `RecordVisibility` has.
- A run finds what is due without mapping every published page.
- A failing target does not lose work: what could not be sent is sent by the next run.

**Non-Goals:**
- Time windows of independent items: the extension publishes no independent items on its own yet.
- Menu lists whose entries change because a page in a folder enters or leaves its window: the page carrying the list is not republished. The target leaves out list entries whose page it does not store, so a removed page disappears from menus anyway.
- Changes made by editing (for example a start time moved into the future on a published page): they show as changed in the status and are the editor's to publish or remove, as today.
- Translations: only the default language is published.

## Decisions

### Time windows in the page checks
`ChainPage` gets `starttime` and `endtime`; the chain reader selects them. A page is outside its window by the same comparison `RecordVisibility` uses (start after now, or an end time set and not after now), with "now" from the context's date aspect, so tests can set it. `PageChain::blocking()` also stops at a page outside its window; folders and spacers stay skipped. `NotPublishable` gets reasons for "starts on", "ended on", and "below a page that starts / ended on", formatted with the backend's date and time format, with new language labels.

*Alternative:* treat an expired page like a hidden one with the same message. Rejected: the editor needs to see the time to understand why.

### Waiting is a field of the publication record
`waits_until` (int, timestamp; 0 = not waiting) is added to `tx_fortletpublisher_publication`. Publishing before the start time writes or updates the page's record for that target with `waits_until` = start time and nothing else. A successful publication or removal, and a run that finds the page not publishable, set it to 0. A waiting record without publication and without failure is deleted instead of keeping an empty record.

*Alternative:* a separate table. Rejected: the record is already per page and target, and the status and page tree read it.

The manual action decides "wait" only when the page itself is publishable except for a start time ahead. If a page above is not yet started, the page does not wait; the editor publishes it after the page above, as the parent rule already requires.

### What a run selects
The run keeps per site and target the time of its last complete run in the TYPO3 registry (`fortlet_publisher`, `scheduled:<site>:<target>`); the first run starts at the time the command is first run, so it does not act on the whole past. For the window (last run, now] it selects:

1. waiting records of the target with `waits_until` <= now: map and publish, or record the failure and end the wait;
2. pages of the site with `endtime` or `starttime` in the window (visible or not, folders included): every published page record of the target that is this page or lies below it is mapped; if the mapping refuses it for a time reason, it is removed, otherwise it is republished when its checksum differs;
3. content elements with `starttime` or `endtime` in the window: the page they belong to is mapped and republished if it is published on the target and its checksum differs.

A page selected more than once is acted on once. Selections 2 and 3 use indexed queries on `starttime` / `endtime`, which the core tables have.

*Alternative:* map every published page in each run and compare. Rejected: costly for large sites, and the run is meant to run often.

### Batches
`TargetClient::batch(Target, list<BatchEntry>)` returns one `Outcome` per entry, by index, built from `results` the same way single responses are built (`created`/`replaced`/`removed` as success, `rejected` with `statusCode`, `error` and `violations`). A failure of the whole request (not reachable, 401, 413, unexpected answer) is returned as that outcome for every entry. The run sorts entries by page depth (publications from the top, removals from the bottom) and cuts them into batches of at most `batchSize` entries (extension configuration, default 50), so that dependencies across batches hold. Results are recorded through the existing `Publisher` recording, so status and page tree need no new paths.

### Retry by not advancing the clock
If any batch request of a target fails as a whole, the run does not store the new last-run time for that target. The next run selects the same window again; publications are idempotent and removing what is not stored counts as success. Entries the target rejected are recorded as failures and are not retried; the editor sees them in the page tree.

### Command and locking
`fortlet:publish:scheduled [site] [target]` runs as the CLI backend user, like `fortlet:shared:publish`. It takes a TYPO3 lock per site and target, so overlapping runs (cron and scheduler, or a slow target) do not act twice; a run that cannot get the lock skips that target and says so. Symfony console commands are offered by the TYPO3 scheduler's "Execute console commands" task, so no scheduler task class is needed.

## Risks / Trade-offs

- [A target stays unreachable for days] → the window grows; the next run acts on all of it at once. The report names the failing target in every run.
- [Times are reached between runs] → pages change on the target up to one run interval late. Installations choose the interval; the README recommends running every few minutes.
- [A page above ends while a subpage is waiting] → the waiting subpage is not publishable at its start time; the run records the failure and ends the wait (spec: waiting pages that are not publishable).
- [Removal order across sites or targets] → each target is handled on its own; pages never span sites.
- [Clock differences between web servers] → all times come from the database values and the command's own clock; only the host that runs the command matters.

## Migration Plan

The database field is added by the schema update (default 0, nothing waits). Installations add the command to the scheduler or cron. Without it, pages outside their window are still refused when publishing, and pages waiting for their start time stay waiting. Rollback: remove the command from the scheduler; the extra field is ignored by older versions.
