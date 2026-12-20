# Tasks

## 1. Queue storage

- [ ] 1.1 Add the tables `tx_fortletpublisher_job` and `tx_fortletpublisher_job_entry` with the index on target, state and page, and a repository: create a job with its entries (cancelling queued entries of the same pages on that target), list queued entries of a site and target in job order, update entry states, count entries per state, list jobs for a user or all, cancel a job, finish jobs, delete jobs finished more than 30 days ago; verify with functional tests of the repository

## 2. Selecting pages

- [ ] 2.1 Walk a subtree level by level (default language, live, not deleted) and keep the pages the user may show; for publishing keep pages that `isPublishable()` and count the others per reason, going on below folders and spacers; for removing keep pages published on or waiting on the target; give the counts for depths 1 to 4 and all in one pass; verify with functional tests over a fixture tree with a hidden section, a folder, a shortcut, a page outside the user's mounts and published pages

## 3. Sending in the scheduled run

- [ ] 3.1 After the reached times, map the queued entries of the site and target batch by batch: record a wait for pages starting later, fail entries of pages no longer publishable with the reason, count unchanged pages as sent without a request; send the rest through `BatchPlan` and `Publisher::batch`, update the entries after each batch, keep entries queued and stop on a failed batch request, finish jobs without queued entries, delete old jobs; verify with functional tests using the test client: 120 entries in three batches, an unchanged page, a page hidden after enqueueing, a page starting later, a rejected entry, an unreachable target followed by a second run, a removal job deepest first
- [ ] 3.2 Add the queued entries sent and failed to the run report and the command output, failures with page and reason; verify with functional tests of the command

## 4. Backend

- [ ] 4.1 Add the AJAX route `fortlet_publisher_queue` with the actions `count`, `enqueue`, `cancel` and `jobs`, checking the target permission, and for `cancel` the job's editor or an admin; verify with functional tests of the controller for each action, a refused target and a refused cancel
- [ ] 4.2 Add the entries with subpages to the context menu (pages with subpages) and to the Publish and Unpublish buttons (Unpublish when the subtree has a page on the target), with the depth dialog (counts per depth, reasons, Queue and Cancel) and the notification after queueing; verify with functional tests of the context menu provider and the buttons, and by hand in the backend
- [ ] 4.3 Add the toolbar item with the job list (own jobs, all for admins; not finished or finished within 24 hours; sent, failed and cancelled of all; failures with page and reason; cancel), the pending badge, and the JavaScript refresh while jobs are pending; verify with functional tests of the item's access and content, and by hand in the backend

## 5. Page tree indicator

- [ ] 5.1 Register the bar icon (SVG in `currentColor`), use it for the status entry, map the states to severities in the order failed, edited, queued, waiting, published, and show queued pages with their pending action; verify with functional tests of the page tree status, and by hand in TYPO3 13.4 and 14 that the bar has the severity colour

## 6. Documentation and integration

- [ ] 6.1 Describe publishing and removing with subpages, the queue, the toolbar item and the new indicator in the README, and that queued jobs need the scheduler task; verify by reading it against the specs
- [ ] 6.2 In the local TYPO3 13.4 installation against the Fortlet test server: queue a section with its subpages, run the command, follow the progress in the toolbar, check the target; queue removing the section and check that its pages are gone; cancel a job half way
- [ ] 6.3 Run `openspec validate publication-queue --strict`, PHPStan, unit and functional tests, and confirm all CI jobs pass
