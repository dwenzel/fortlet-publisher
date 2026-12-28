# scheduled-publishing Specification

## Purpose

Defines the console command that acts on start and end times reached since its previous run: publishing pages that wait for their start time, removing pages whose end time or that of a page above was reached, republishing pages whose content entered or left its time window, sending the changes per target in ordered batches, retrying a failed batch request in the next run, and reporting the result.

## Requirements

### Requirement: Command for reached times
The extension SHALL provide a console command that acts on start and end times reached since its previous run and sends queued entries, for one site or all sites, and for one target or all targets of a site. Installations SHALL be able to run it repeatedly, for example from the TYPO3 scheduler or cron. A run SHALL change nothing that is not due or queued, and running it twice in a row SHALL act only once.

#### Scenario: Nothing due
- **WHEN** the command runs, no start or end time was reached since the previous run, and nothing is queued
- **THEN** nothing is sent to any target

#### Scenario: One target
- **WHEN** the command runs for the site "Main" and the target `preview`
- **THEN** only pages of "Main" on `preview` are acted on, and only jobs for `preview` are sent

#### Scenario: Second run
- **GIVEN** a run has removed the page "Offer" whose end time was reached
- **WHEN** the command runs again
- **THEN** nothing is sent for "Offer"

#### Scenario: Queued job
- **GIVEN** a job publishing "Services" with its subpages to `preview` is queued
- **WHEN** the command runs for the site "Main"
- **THEN** the job's entries are sent to `preview`, and a second run sends nothing for them

### Requirement: Waiting pages are published at their start time
A page that waits on a target for its start time SHALL be published to that target by the first run after its start time, if it is publishable then. If it is not publishable for another reason, the run SHALL record the failure with its reason and the page SHALL no longer wait.

#### Scenario: Start time reached
- **GIVEN** the page "Campaign" waits on `preview` for its start time 1 March, 08:00
- **WHEN** the command runs at 08:05 on 1 March
- **THEN** "Campaign" is published to `preview` and recorded as published

#### Scenario: Hidden in the meantime
- **GIVEN** the page "Campaign" waits on `preview` and was hidden before its start time
- **WHEN** the command runs after its start time
- **THEN** nothing is sent for "Campaign", the failure says that hidden pages are not published, and the page no longer waits

### Requirement: Published pages are removed at their end time
A page published on a target SHALL be removed from it by the first run after it stopped being publishable because its own end time, or the end time of a page above it, was reached. Its published subpages SHALL be removed in the same run, before it.

#### Scenario: End time reached
- **GIVEN** the page "Offer" is published on `preview` and ends on 31 May, 18:00
- **WHEN** the command runs after that time
- **THEN** "Offer" is removed from `preview` and its record for `preview` is gone

#### Scenario: End time of a page above
- **GIVEN** "Offer" ends on 31 May and its subpage "Conditions" is published on `preview`
- **WHEN** the command runs after that time
- **THEN** "Conditions" and "Offer" are removed from `preview`

### Requirement: Pages follow the time windows of their content
A published page SHALL be republished by the first run after a content element on it entered or left its time window, if the page's data differs from what was sent.

#### Scenario: Content element ends
- **GIVEN** the published page "Events" shows the element "Early bird offer" that ends on 1 April
- **WHEN** the command runs after that time
- **THEN** "Events" is republished without the element

### Requirement: Batches per target
A run SHALL send each target its publications and removals in batch requests of at most a configurable number of entries, with pages above sent before the pages below them and removed pages below removed before the pages above them. It SHALL record each entry's result as a single request's result would be recorded; a rejected entry SHALL NOT stop the others. If a batch request fails as a whole, its entries SHALL be recorded as failed with that reason and sent again by the next run.

#### Scenario: One entry rejected
- **GIVEN** a run publishes "Campaign" and removes "Offer" on `preview`
- **WHEN** the target rejects "Campaign" and removes "Offer"
- **THEN** the failure of "Campaign" is recorded with the target's message and the record of "Offer" is gone

#### Scenario: Target not reachable
- **WHEN** a run cannot reach `preview`
- **THEN** every entry for `preview` is recorded as failed and the next run sends them again

#### Scenario: More entries than one batch takes
- **GIVEN** batches of at most 50 entries
- **WHEN** a run removes 120 pages from `preview`
- **THEN** three batch requests are sent

### Requirement: Report of a run
The command SHALL report per site and target how many pages were published, removed and republished because of reached times, how many queued entries were sent and how many of them failed, and every failure with the page and its reason. It SHALL exit with an error code if any entry failed. The API key SHALL NOT appear in the report.

#### Scenario: Report
- **WHEN** a run publishes one page and removes two on `preview`
- **THEN** the report shows 1 published and 2 removed for `preview`

#### Scenario: Report of queued entries
- **WHEN** a run sends 50 queued entries to `preview`, of which one is rejected
- **THEN** the report shows 50 queued entries sent and 1 failed for `preview`, names the failed page with its reason, and the command exits with an error code

### Requirement: Items of records that are gone are removed
A run SHALL remove from a target every independent item whose record was deleted or hidden, whose end time was reached, or whose table no longer has an entry in the site's mapping file. It SHALL send these removals in the batch requests of that target, after the publications, and record them as a single removal is recorded. The report SHALL show the number of removed items per site and target.

#### Scenario: Deleted contact
- **GIVEN** the contact "Ada" is published on `preview` and was deleted in TYPO3
- **WHEN** the command runs
- **THEN** "Ada" is removed from `preview`, her record for `preview` is gone, and the report shows 1 removed item for `preview`

#### Scenario: Hidden contact
- **GIVEN** the contact "Grace" is published on `preview` and was hidden
- **WHEN** the command runs
- **THEN** "Grace" is removed from `preview`

#### Scenario: Contact no page refers to
- **GIVEN** the contact "Ada" of an `own` entry is published on `preview`, visible, and no page refers to her any more
- **WHEN** the command runs
- **THEN** nothing is sent for "Ada"

### Requirement: Runs remove unused items of pages
A run SHALL remove from a target every item of a `withPages` entry that no published page there refers to, when the references of that target are recorded. It SHALL send and report these removals as it does for items of records that are gone.

#### Scenario: Unused contact that follows its pages
- **GIVEN** the contact "Ada" of a `withPages` entry is published on `preview`, visible, the references of `preview` are recorded, and no published page there refers to her
- **WHEN** the command runs
- **THEN** "Ada" is removed from `preview`, and the report counts her among the removed items
