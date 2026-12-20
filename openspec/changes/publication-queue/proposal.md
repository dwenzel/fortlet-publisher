# Proposal

## Why

Editors publish and remove one page at a time. A section with its subpages, or a whole site, means hundreds or thousands of single actions; a site tree can easily hold more than a thousand publishable pages. Sending that many in one backend request is not possible either: mapping and sending them takes far longer than a web request may run. Editors need to hand over a page with its subpages and see how far the work has got.

The page tree indicator is also larger than it needs to be: it uses the upload icon, which competes with the page title for space.

## What Changes

- Editors can publish a page with its subpages to a target, or remove it with its subpages from a target, choosing the depth: 1, 2, 3 or 4 levels below the page, or all levels. Publishing or removing a single page stays as it is.
- Choosing it only records the work as a job in a queue: the pages it covers, the target, the action and who asked for it. Nothing is sent in the backend request.
- The existing console command (`fortlet:publish:scheduled`, run from the scheduler or cron) also sends queued entries, in the same ordered batches of at most `batchSize` entries: pages above before the pages below when publishing, pages below first when removing. Unchanged pages are not sent again. Each result is recorded as a single publication's result is.
- A backend toolbar item shows the editor's jobs with their progress (sent n of m), their failures with page and reason, and lets the editor cancel what is not yet sent.
- The page tree shows queued pages, and its indicator becomes a thin vertical bar at the right edge of the row, coloured by state: failed, edited, queued, waiting, published.

## Capabilities

### New Capabilities
- `publication-queue`: jobs for publishing or removing a page with its subpages: which pages a job covers, how it is sent by the command, cancelling, and how its progress and failures are shown.

### Modified Capabilities
- `manual-publishing`: the context menu and the header bar offer publishing and removing with subpages, with a choice of depth.
- `scheduled-publishing`: the command also sends queued entries, and its report counts them.
- `page-tree-status`: the indicator is a thin bar coloured by state, and a queued page shows its pending action.

## Impact

- Database: two new tables, jobs and their entries.
- Backend: a dialog to choose the depth, new entries in the context menu and the header bar, a new backend route to enqueue, cancel and read progress, a toolbar item with a small JavaScript module.
- Scheduling: `ScheduledRun` reads the queue after the reached times; `BatchPlan` and `Publisher::batch` are reused.
- Page tree: own bar icon (SVG in the current text colour), new severity mapping, queued state from the queue table.
- No change to the Fortlet server contract. Large jobs make the request body limit more likely to matter (see the existing note on batch size).
