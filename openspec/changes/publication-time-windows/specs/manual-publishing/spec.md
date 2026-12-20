## ADDED Requirements

### Requirement: Publishing before the start time
Choosing a publish entry for a page that is publishable except that its start time lies ahead SHALL send nothing and SHALL record that the page waits for its start time on the chosen target. The editor SHALL be told that the page will be published on that target at its start time. Choosing the remove entry for a waiting page SHALL end the wait; if the page is also published on that target, it SHALL be removed as well.

#### Scenario: Publish before the start time
- **WHEN** the editor chooses "Publish to Preview" for "Campaign", which starts on 1 March, 08:00
- **THEN** nothing is sent, "Campaign" waits on "Preview", and a notification says it will be published on "Preview" on 1 March, 08:00

#### Scenario: Cancel the wait
- **GIVEN** "Campaign" waits on "Preview" and was never published there
- **WHEN** the editor chooses "Remove from Preview"
- **THEN** nothing is sent and "Campaign" no longer waits on "Preview"

#### Scenario: Page above not yet started
- **WHEN** the editor publishes a page below a page whose start time lies ahead
- **THEN** nothing is sent, the page does not wait, and the notification says which page above it is in the way
