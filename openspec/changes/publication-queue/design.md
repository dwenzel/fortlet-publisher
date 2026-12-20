# Design

## Context

See proposal.md for the motivation. Current state:

- Single pages are published or removed through the AJAX route `fortlet_publisher_page` (`PageActionController`), from the context menu (`PageContextMenuProvider`, `context-menu-actions.js`) and the header bar (`PublishButtons`, `publish-buttons.js`).
- `fortlet:publish:scheduled` runs `ScheduledRun` per site and target, under a lock per site and target. It selects reached times (`DueSelector`), orders entries with `BatchPlan` and sends them through `Publisher::batch`, which records each result like a single request. A batch request that fails as a whole leaves the registry time where it was, so the next run tries again.
- `PageMapper::isPublishable()` answers whether a page can be offered for publishing. It is cheap: the structure and type checks, no content mapping. Over a tree of about 2,500 pages it takes a few seconds, bootstrap included.
- The page tree shows one `StatusInformation` per page, built by `PageTreeStatus`: icon `actions-upload`, severity info, warning or error. TYPO3 13 and 14 show only the first entry of a row (highest severity, then priority), as a small icon at the right edge. TYPO3 13 colours it with the class `text-<severity>`; TYPO3 14 sets `node-information-<severity>` on the surrounding element.
- The backend toolbar takes items implementing `ToolbarItemInterface`; they are registered through autoconfiguration in both versions.

## Goals / Non-Goals

**Goals:**
- Enqueueing stays fast and does no mapping, whatever the size of the subtree.
- One run of the command does all the work, including for large jobs; progress is visible while it runs.
- Sending reuses the batch path of the scheduled run, so ordering, recording and retries behave the same.

**Non-Goals:**
- Sending in the backend request, or driven by the browser.
- Items and shared documents in jobs: only pages.
- Translations: only the default language is published, as before.
- A size limit for batches (see the board note on the request body limit); the batch size setting stays the only limit.
- Notifications outside the backend (mail) when a job finishes.

## Decisions

### Two tables: jobs and entries
`tx_fortletpublisher_job`: site, target, page, depth (0 = all levels), action (publish or remove), backend user, created, finished and cancelled times, and the number of entries. `tx_fortletpublisher_job_entry`: job, page, its level below the job's page, state (queued, sent, failed, cancelled), reason, time of the state. The progress is counted from the entries, so a run only updates entry rows.

The rule "one pending entry per page and target" is kept by enqueueing: before inserting the new entries, queued entries of the same pages on that target are set to cancelled. An index on (target, state, page) keeps this cheap.

*Alternative:* a queued state in the publication record. Rejected: a job needs its own list of pages and their outcome for the progress, and a removal job also covers pages without a record.

### Selecting pages without mapping
The subtree is read level by level from `pages` (default language, live, not deleted), one query per level, as far as the depth reaches. Each page is kept only if the editor may show it (web mount and page permission). For publishing, the page also has to pass `isPublishable()`. Folders and spacers fail that check, but the walk still goes on below them; pages below a hidden page or a page of another unpublished type fail it as well, so a hidden section is left out with its subpages. The reasons are counted per `NotPublishable` reason for the dialog. For removing, the pages are those with a publication record on the target that is published or waiting.

The dialog asks once and gets the counts for every depth (1 to 4, and all) and the reasons for each. Switching the depth then needs no request. Confirming sends page, target, action and depth; the server selects again and records the job, so the job matches the tree at that moment.

*Alternative:* select at send time. Rejected: the editor would not know beforehand how many pages a job covers, and the progress would have no total.

### Sending in the scheduled run
After the reached times, `ScheduledRun` reads the queued entries of the site and target, oldest job first. Each page is mapped then:

- `NotPublishable` with reason `startsLater` records a wait, as the manual action does, and the entry counts as sent.
- Any other `NotPublishable` marks the entry failed with the reason. The publication record is not touched, as with the manual action.
- An unchanged checksum, with no failure recorded, marks the entry sent without a request.

Everything else goes into a `BatchPlan`: publications by level, removals deepest first, the same as for reached times. The run then sends batch after batch through `Publisher::batch` and updates the entries after each batch, so the toolbar sees the progress. If a batch request fails as a whole, its entries stay queued, the run stops sending that target's queue, and, as for reached times, the registry time is not advanced.

Mapping happens batch by batch, not for the whole job first, so a large job does not hold every document in memory.

A job is finished when it has no queued entries; the run sets the finished time. Jobs finished more than 30 days ago are deleted by the run.

*Alternative:* a limit of entries per run. Rejected for now: the lock already keeps runs from overlapping, and stopping in the middle only delays the job. If runs become too long for the scheduler, a limit can be added without changing the specs.

### Backend: one route, a dialog, entries in menu and buttons
A new AJAX route `fortlet_publisher_queue` has the actions `count`, `enqueue`, `cancel` and `jobs`. Permission for the target is checked as for single pages. `cancel` is allowed for the job's own editor and for admins.

The context menu gets the two entries per target when the page has subpages; that check is one query. The header bar shows the entries inside the Publish and Unpublish dropdowns, after a divider. Unpublish needs to know whether the subtree has a page on the target. That is the level walk restricted to recorded pages, done only when the page has subpages.

The dialog uses the backend's `Modal`. It has a select for the depth, the count and the reasons, and Queue and Cancel buttons. After queueing, a notification names the count and the target, and the toolbar item is told to refresh.

### Toolbar item
A `ToolbarItemInterface` implementation is shown when the user may publish to any target. Its dropdown lists the jobs: the editor's own, or all for admins, not finished or finished within 24 hours. A small JavaScript module fetches the list from the `jobs` action every 10 seconds while a listed job has queued entries, and stops when none has. The badge shows the number of pending jobs.

### Tree indicator: own bar icon in the current colour
A new icon `fortlet-status-bar` is registered (SVG, a narrow vertical bar, `fill="currentColor"`). It replaces `actions-upload` in the status entry, so the tree's colouring for the severity applies to it. States map to severities:

| State | Severity |
|---|---|
| failed | error |
| edited | warning |
| queued | notice |
| waiting | info |
| published | ok |

The most important state among the listed targets, in this order, sets the severity of the entry. Queued entries are read in one query for the pages of the tree level, like the publication records.

*Alternative:* the overlay of the page icon. Rejected: TYPO3 uses that overlay for hidden, timed and restricted pages, which are exactly the pages whose state matters.

## Risks / Trade-offs

- [The colour does not reach the SVG in one of the versions] → check in TYPO3 13 and 14 during implementation. If TYPO3 14 does not set `color`, add a small backend stylesheet for `.node-information-*`.
- [A long run delays reached times of the same target] → acceptable; reached times are handled first in each run, and the queue after them.
- [Selection over a very large tree in the dialog request takes seconds] → one request for all depths, a loading indicator in the dialog; the walk does no mapping.
- [Large jobs hit the request body limit of the target] → the same as for reached times; documented, handled when it occurs.
- [Tree changes between enqueueing and sending] → pages are mapped at send time; moved or deleted pages fail with their reason, and new pages are not in the job.

## Migration Plan

The tables are added by the schema update. Without the scheduler task, jobs stay queued; the README says so, and the toolbar shows that a job waits for the next run. Rollback: remove the entries from the queue (cancel), then the older version ignores the tables.
