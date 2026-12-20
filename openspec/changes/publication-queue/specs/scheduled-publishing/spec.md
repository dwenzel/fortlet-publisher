## MODIFIED Requirements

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

### Requirement: Report of a run
The command SHALL report per site and target how many pages were published, removed and republished because of reached times, how many queued entries were sent and how many of them failed, and every failure with the page and its reason. It SHALL exit with an error code if any entry failed. The API key SHALL NOT appear in the report.

#### Scenario: Report
- **WHEN** a run publishes one page and removes two on `preview`
- **THEN** the report shows 1 published and 2 removed for `preview`

#### Scenario: Report of queued entries
- **WHEN** a run sends 50 queued entries to `preview`, of which one is rejected
- **THEN** the report shows 50 queued entries sent and 1 failed for `preview`, names the failed page with its reason, and the command exits with an error code
