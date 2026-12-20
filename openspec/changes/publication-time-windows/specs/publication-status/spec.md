## ADDED Requirements

### Requirement: Waiting for the start time
The extension SHALL record per page and target that a page waits for its start time, with that time. A successful publication or removal of the page on that target, or a run that finds the page not publishable, SHALL end the wait. The status of a waiting page SHALL report the wait and its time alongside its state.

#### Scenario: Waiting, never published
- **GIVEN** "Campaign" waits on `preview` for 1 March, 08:00
- **WHEN** its status for `preview` is requested
- **THEN** the status is not published, with the wait for 1 March, 08:00

#### Scenario: Published at the start time
- **GIVEN** "Campaign" waits on `preview`
- **WHEN** it is published to `preview` successfully
- **THEN** its status is published and it no longer waits
