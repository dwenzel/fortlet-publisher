## MODIFIED Requirements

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
