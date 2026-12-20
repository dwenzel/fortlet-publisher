# Tasks

## 1. Time windows in the page checks

- [x] 1.1 Read `starttime` and `endtime` into the page chain and stop at pages above that are outside their window (folders and spacers still skipped); verify with unit tests of `PageChain::blocking()` for a page above before its start, after its end, within its window, and an ended folder
- [x] 1.2 Refuse pages outside their own window and pages below such a page, with reasons naming the time (new `NotPublishable` reasons and language labels, date and time in the backend format); verify with functional tests of the page mapping for a page before its start, after its end, within its window and below an ended page, with the time set through the context

## 2. Waiting pages

- [x] 2.1 Add `waits_until` to the publication record and the repository (set, end, list due records of a target, delete a record left empty); verify with functional tests of the repository
- [x] 2.2 Report the wait in the status and in the page tree indicator (information severity, text with target and time); verify with functional tests of the status service and the page tree status provider
- [x] 2.3 In the publish action, record the wait instead of sending when only the page's own start time is ahead, and tell the editor; the remove action ends a wait and removes the page if it is published; verify with functional tests of the page action controller for publishing before the start time, cancelling a wait, cancelling with a publication, and a page below a page not yet started

## 3. Batches in the target client

- [x] 3.1 Add `TargetClient::batch()` and its HTTP implementation: entries for publishing and removing pages and items, one outcome per entry from `results`, the whole-request failure for every entry; verify with unit tests against recorded responses (mixed results, rejected entry with violations, 401, 413, not reachable)

## 4. Scheduled run

- [x] 4.1 Select what is due for a site and target in a time window: waiting records due, published pages at or below pages whose start or end time lies in the window, pages of content elements whose start or end time lies in the window; each page once; verify with functional tests over a fixture tree with set times
- [x] 4.2 Decide per selected page: publish, remove (with its published subpages, deepest first) or republish when the checksum differs; build ordered batches of at most `batchSize` entries (new extension configuration, default 50); verify with unit tests of the ordering and cutting and functional tests of the decisions
- [x] 4.3 Record each entry's result through the existing recording, end waits, and keep the last-run time per site and target in the registry, not advancing it when a batch request failed as a whole; verify with functional tests using a test client for success, a rejected entry and an unreachable target followed by a second run
- [x] 4.4 Add the command `fortlet:publish:scheduled [site] [target]` with a lock per site and target and a report (counts per target, failures with page and reason, error exit code on failures, no API key); verify with functional tests of the command and its exit codes

## 5. Documentation and integration

- [x] 5.1 Describe time windows, waiting pages and the command (scheduler or cron, recommended interval, `batchSize`) in the README; verify by reading it against the specs
- [x] 5.2 In the local TYPO3 13.4 installation against the Fortlet test server: publish a page before its start time and let the command publish it; set an end time on a published page with a published subpage and let the command remove both; end a content element on a published page and let the command republish it; check the target after each run
- [x] 5.3 Run `openspec validate publication-time-windows --strict`, PHPStan, unit and functional tests, and confirm all CI jobs pass
