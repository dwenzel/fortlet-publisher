## ADDED Requirements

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
