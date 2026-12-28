## ADDED Requirements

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
