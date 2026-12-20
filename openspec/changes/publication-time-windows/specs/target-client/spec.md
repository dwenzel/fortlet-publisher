## ADDED Requirements

### Requirement: Batches of publications and removals
The extension SHALL send several publications and removals of pages and independent items to a target in one batch request, as the Fortlet API contract 1.0.0 defines it. The outcome of each entry SHALL be reported by kind as for the single request: success, rejected with the target's messages, or another failure. If the whole request fails (target not reachable, API key refused, body too large), every entry SHALL be reported with that outcome.

#### Scenario: Mixed results
- **WHEN** a batch publishes the page `P` and removes the page `Q`, and the target rejects `P`
- **THEN** the outcome of `P` is rejected with the target's messages and the outcome of `Q` is success

#### Scenario: Target not reachable
- **WHEN** a batch is sent to a target that cannot be reached
- **THEN** every entry has the outcome not reachable

#### Scenario: Removing an unknown page
- **WHEN** a batch removes a page the target does not store
- **THEN** the outcome of that entry is success
