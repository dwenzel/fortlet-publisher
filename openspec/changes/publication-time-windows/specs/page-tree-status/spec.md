## ADDED Requirements

### Requirement: Waiting pages in the page tree
A page that waits for its start time on a target SHALL show the status indicator, and its text SHALL say that the page will be published on that target at its start time. The wait SHALL be shown as information unless another listed target has a more important state.

#### Scenario: Waiting page
- **GIVEN** "Campaign" waits on "Preview" for 1 March, 08:00
- **WHEN** the editor views the page tree
- **THEN** "Campaign" shows an indicator whose text says it will be published on "Preview" on 1 March, 08:00
