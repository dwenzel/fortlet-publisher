# Proposal

## Why

Pages in TYPO3 can carry a start and an end time. The extension already leaves out content elements outside their time window, but it still publishes a page whose end time has passed, and nothing happens on the target when a start or end time is reached. A target is a pure data store and knows no time logic, so the extension has to decide: what is outside its time window must not be on the target, and what enters or leaves its window must be published or removed when that time comes.

## What Changes

- A page outside its start and end time is not publishable; the mapping says when it starts or when it ended (a new requirement next to "Publishable pages").
- A page below a page that is outside its time window is not publishable, as below a hidden page; folders and spacers are skipped as before.
- Publishing a page before its start time records that the page waits for that time on the chosen target; the editor is told when it will be published.
- A console command acts on reached times, for one site or all, and one target or all:
  - publishes waiting pages whose start time is reached,
  - removes published pages that are no longer publishable because of an end time (theirs or a page's above them), together with their published subpages,
  - republishes published pages whose data changed because a content element entered or left its time window.
  It sends each target batch requests of limited size, ordered by the page tree, and records every result as a single request's result would be.
- The target client sends batches (`POST /api/v1/backend/batch`, contract 1.0.0).
- The page tree status shows a page waiting for its start time.

## Capabilities

### New Capabilities
- `scheduled-publishing`: acting on reached start and end times: which pages are published, removed or republished, how the command runs, and how results are recorded.

### Modified Capabilities
- `page-mapping`: pages outside their time window, and pages below such a page, are not publishable.
- `manual-publishing`: publishing a page before its start time records it as waiting and tells the editor.
- `publication-status`: a page can wait for its start time on a target; the status reports it.
- `target-client`: batches of publications and removals.
- `page-tree-status`: the indicator shows a page waiting for its start time.

## Impact

- Mapping: the page and ancestor checks (`StructurePageMapper`, `PageChain`, `ChainPage`), new reasons in `NotPublishable` and the language labels.
- Publication records: a waiting state per page and target (database field), the status service, the page tree status.
- Client: `TargetClient::batch` and its HTTP implementation, outcomes per entry.
- New console command, which installations can run from the TYPO3 scheduler or cron; no new dependency.
- No change to the Fortlet server contract; the batch endpoint exists in 1.0.0.
