# publication-queue Specification

## Purpose

Editors publish or remove a page together with its subpages as a queued job: enqueueing only records the pages, the scheduled run sends them in batches, and the backend shows the progress, the failures and a way to cancel.

## Requirements

### Requirement: Enqueue a page with its subpages
An editor SHALL be able to enqueue, for a page and a usable target the editor may publish to, the publication or the removal of the page with its subpages down to a chosen depth: 1, 2, 3 or 4 levels below the page, or all levels. Enqueueing SHALL record a job with the page, the depth, the target, the action, the editor and the time, and one entry per page it covers. Enqueueing SHALL send nothing to the target and SHALL NOT map pages.

#### Scenario: Publish a section two levels deep
- **GIVEN** "Services" has 4 subpages, which have 10 subpages, which have 30 subpages
- **WHEN** the editor enqueues publishing "Services" with 2 levels to "Preview"
- **THEN** a job with 15 entries is recorded for "Preview" and nothing is sent

#### Scenario: Target the editor may not use
- **WHEN** an editor without permission for "Production" sends a request to enqueue a job for "Production"
- **THEN** the request is refused and no job is recorded

### Requirement: Pages a publication job covers
A publication job SHALL cover the chosen page and the pages below it down to the chosen depth that can be offered for publishing at the time of enqueueing, and that the editor may access. Folders and spacers SHALL NOT be entries, but the pages below them SHALL be counted at their depth below the chosen page as in the page tree. The dialog SHALL say how many pages are left out and why, grouped by reason.

#### Scenario: Hidden page and its subpages left out
- **GIVEN** a subpage "Archive" of "Services" is hidden and has 5 subpages
- **WHEN** the editor enqueues publishing "Services" with all levels
- **THEN** neither "Archive" nor its subpages are entries, and the dialog said that 6 pages are left out

#### Scenario: Page outside the editor's mounts
- **WHEN** the editor enqueues a job for a page that has subpages the editor may not access
- **THEN** those subpages are not entries

### Requirement: Pages a removal job covers
A removal job SHALL cover the chosen page and the pages below it down to the chosen depth that are published on the target or wait there for their start time, whether they are still publishable or not.

#### Scenario: Remove a section including a hidden page
- **GIVEN** "Services" and its subpages "Offer" and "Archive" are published on "Preview", and "Archive" was hidden afterwards
- **WHEN** the editor enqueues removing "Services" with all levels from "Preview"
- **THEN** the job covers "Services", "Offer" and "Archive"

### Requirement: Sending queued entries
Queued entries SHALL be sent by the command that acts on reached times, per site and target, after the reached times. Entries SHALL be sent in batches of at most the configured batch size, pages above before the pages below them when publishing, and pages below before the pages above them when removing. Each entry's result SHALL be recorded as a single publication's or removal's result is, and a rejected entry SHALL NOT stop the others.

#### Scenario: Job sent in batches
- **GIVEN** a job with 120 entries for "Preview" and a batch size of 50
- **WHEN** the command runs
- **THEN** three batch requests are sent, and all 120 pages are recorded as published on "Preview"

### Requirement: Failed batch requests are sent again
If a batch request with queued entries fails as a whole, for example because the target cannot be reached, its entries SHALL stay queued and SHALL be sent by the next run.

#### Scenario: Target not reachable
- **WHEN** the command cannot reach "Preview" while sending a job
- **THEN** the entries of the failed batch request are still queued after the run, and the next run sends them

### Requirement: Pages are mapped when they are sent
Each queued page SHALL be mapped when it is sent, not when it was enqueued. A publication entry whose page and referred items are unchanged since their last successful publication on that target SHALL count as sent without a request; if only referred items changed, only they SHALL be sent. A page that is no longer publishable when it is sent SHALL be recorded as a failure of that entry with the reason. A page whose own start time lies ahead SHALL wait for it, as when published by hand.

#### Scenario: Unchanged page
- **GIVEN** a job entry for "Offer", which is published on "Preview" and was not edited since
- **WHEN** the command runs
- **THEN** nothing is sent for "Offer" and its entry counts as sent

#### Scenario: Unchanged page with a changed item
- **GIVEN** a job entry for "Team", which is unchanged on "Preview", and its contact "Ada" was edited since her publication
- **WHEN** the command runs
- **THEN** only "Ada" is sent, and the entry of "Team" counts as sent

#### Scenario: Hidden before sending
- **GIVEN** a job entry for "Offer" and "Offer" was hidden after the job was enqueued
- **WHEN** the command runs
- **THEN** nothing is sent for "Offer" and its entry failed with the reason that hidden pages are not published

### Requirement: One pending action per page and target
A page SHALL have at most one pending entry per target. Enqueueing a job that covers a page with a pending entry on that target SHALL replace that entry with the new job's action; the earlier job SHALL count the replaced entry as cancelled.

#### Scenario: Removal enqueued after publication
- **GIVEN** a pending publication of "Offer" to "Preview"
- **WHEN** the editor enqueues removing "Offer" from "Preview"
- **THEN** only the removal is pending, and the first job shows "Offer" as cancelled

### Requirement: Progress in the toolbar
The backend toolbar SHALL show an item listing the jobs the editor enqueued, and for admins all jobs, that are not finished or finished within the last 24 hours. Each job SHALL show its page, depth, action and target, the number of entries sent, failed and cancelled out of all entries, and its failures with page and reason. Entries sent SHALL count only entries that were settled without a failure; failed and cancelled entries SHALL NOT count as sent.

#### Scenario: Running job
- **GIVEN** a job "Publish Services, all levels, to Preview" with 1720 entries, of which 350 were sent and 2 failed
- **WHEN** the editor opens the toolbar item
- **THEN** it shows the job with "350 of 1720 sent, 2 failed" and lists the 2 failed pages with their reasons

#### Scenario: Finished job with a failure
- **GIVEN** a job with 3 entries has finished, 2 of them sent and 1 failed
- **WHEN** the editor opens the toolbar item
- **THEN** it shows the job with "2 of 3 sent, 1 failed"

#### Scenario: Another editor's job
- **WHEN** an editor opens the toolbar item while only another editor's jobs exist
- **THEN** the item lists no jobs

### Requirement: Toolbar item updates
The toolbar item SHALL be shown to editors who may publish to at least one target. It SHALL mark that jobs are pending and SHALL refresh its content while a listed job is not finished. Reading the progress SHALL send no requests to any target.

#### Scenario: Job finishes while the backend is open
- **GIVEN** the toolbar item shows a job with entries still queued
- **WHEN** a run sends the remaining entries
- **THEN** the item shows the job as finished without a reload of the backend, and no longer marks pending jobs

#### Scenario: Editor without targets
- **WHEN** an editor without permission for any target opens the backend
- **THEN** the toolbar has no item for publishing jobs

### Requirement: Cancel a job
The editor who enqueued a job, and admins, SHALL be able to cancel it. Cancelling SHALL drop its entries that are not yet sent; entries already sent SHALL stay as they are.

#### Scenario: Cancel half way
- **GIVEN** a job with 1720 entries, of which 350 were sent
- **WHEN** the editor cancels it
- **THEN** the next run sends nothing for it, and the job shows 350 sent and 1370 cancelled

### Requirement: Reasons of failed entries
The reason of a failed entry of a job SHALL name the kind and message of the failure and, when the target rejected it, the first three violations with their locations and the number of further ones. The toolbar SHALL show this reason with the page.

#### Scenario: Entry rejected for its parent
- **WHEN** an entry of a job is rejected with the violation `/parent: parent page is not stored`
- **THEN** the toolbar lists the page with a reason that contains `/parent: parent page is not stored`

### Requirement: Jobs of chosen pages
An editor SHALL be able to enqueue, for a usable target the editor may publish to, the publication of a chosen set of pages of one site as one job, as the publishing module does for the pages its filter lists. The job SHALL cover the chosen pages that can be offered for publishing at the time of enqueueing and that the editor may access, and the pages above that are not on the target if the editor includes them. It SHALL NOT cover other pages below them.

#### Scenario: Chosen pages only
- **GIVEN** a page "Services" with 20 subpages, of which the editor chose 6
- **WHEN** the editor enqueues the chosen pages for Preview
- **THEN** the job has 6 entries and none of the other 14 subpages is queued

#### Scenario: Chosen page hidden meanwhile
- **GIVEN** the editor chose 6 pages and one of them was hidden before enqueueing
- **WHEN** the editor enqueues them
- **THEN** the job has 5 entries and the dialog had named the hidden page as left out

### Requirement: Sending a job of chosen pages
The entries of a job of chosen pages SHALL be sent, replaced and cancelled like those of a job of a page with its subpages, pages above before pages below.

#### Scenario: Chosen pages on two levels
- **GIVEN** a job of chosen pages with "Services" and one of its subpages, both edited
- **WHEN** the run sends the job
- **THEN** "Services" is sent before its subpage

### Requirement: Chosen pages in the toolbar
The toolbar item SHALL show a job of chosen pages, instead of its page and depth, as covering that number of chosen pages below the page selected when it was enqueued, with its action and target, and with its progress and failures like every other job.

#### Scenario: Job of chosen pages
- **GIVEN** a job of 6 chosen pages below "Services" for Production
- **WHEN** the editor opens the toolbar item
- **THEN** it shows the job as "Publish 6 chosen pages below Services to Production" with its progress

### Requirement: Jobs of chosen records
A job SHALL be able to hold records of `own` entries instead of pages, all of one site and target. Its entries SHALL be sent as single publications of the records are, in batch requests of the usual size, and recorded per record. The job SHALL show in the toolbar with the number of records and the title of the page or folder that holds them.

#### Scenario: Folder of events
- **WHEN** a job with 38 event records of the folder "Events" for "Preview" is sent
- **THEN** their items are sent in batch requests, each record is recorded as published or failed, and the toolbar shows the job as "38 records of Events"

#### Scenario: Record hidden meanwhile
- **GIVEN** a queued job holds the event "Summit"
- **WHEN** "Summit" is hidden before its entry is sent
- **THEN** its entry fails with the reason that the record is hidden, and the other entries are sent

### Requirement: Removals of unused items in jobs
A job that publishes or removes pages SHALL, after its last page entry for a target was sent, remove the items of `withPages` entries that no published page there refers to any more because of this job. These removals SHALL count as entries of the job and show in its progress.

#### Scenario: Removing a branch
- **GIVEN** the contacts "Ada" and "Grace" of a `withPages` entry are used only on pages of the branch "Team"
- **WHEN** a job removes "Team" with its subpages from "Preview"
- **THEN** after the pages, the job removes "Ada" and "Grace" from "Preview", and its progress counts them
