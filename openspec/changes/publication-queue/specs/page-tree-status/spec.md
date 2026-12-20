## MODIFIED Requirements

### Requirement: Status indicator per page
The page tree SHALL show a status indicator for each page that has a publication record or a queued entry on a target of its site: a thin vertical bar at the right edge of the page's row. Its text SHALL list each such target with the page's state there: published, edited since publication, last attempt failed, waiting, or queued. Pages without a record or queued entry SHALL show no indicator. Only targets the editor may publish to SHALL be listed.

#### Scenario: Published and unchanged
- **GIVEN** "Team" was published to "Preview" and not edited since
- **WHEN** the editor views the page tree
- **THEN** "Team" shows the bar, whose text says it is published on "Preview"

#### Scenario: Edited after publication
- **GIVEN** "Team" was published to "Preview" and its page properties were saved afterwards
- **WHEN** the editor views the page tree
- **THEN** the text of the indicator of "Team" says it was edited since its publication on "Preview"

#### Scenario: Last attempt failed
- **GIVEN** the last attempt to publish "Team" to "Production" was rejected
- **WHEN** the editor views the page tree
- **THEN** the text of the indicator of "Team" says that publishing to "Production" failed, with the kind of failure

#### Scenario: Never published
- **WHEN** the editor views a page that was never published and is not queued
- **THEN** the page has no publication indicator

#### Scenario: Target the editor may not use
- **GIVEN** "Team" is published on "Production" and the editor may publish only to "Preview"
- **WHEN** the editor views the page tree
- **THEN** the indicator does not mention "Production"

### Requirement: Severity of the indicator
The indicator SHALL reflect the most important state among the listed targets, in this order, each with its own colour: a failed attempt (error), an edit since publication (warning), a queued action (notice), waiting for the start time (information), published (success).

#### Scenario: Mixed states
- **GIVEN** "Team" is published and unchanged on "Preview" and its last attempt on "Production" failed
- **WHEN** the editor views the page tree
- **THEN** the bar is shown in the error colour and its text mentions both targets

#### Scenario: Published
- **GIVEN** "Team" is published and unchanged on "Preview" and on nothing else
- **WHEN** the editor views the page tree
- **THEN** the bar is shown in the success colour

## ADDED Requirements

### Requirement: Queued pages in the page tree
A page with a queued entry on a target SHALL show in the indicator's text that it is queued for publication or for removal on that target. When the entry is sent or cancelled, the page SHALL show its state from the publication records again.

#### Scenario: Queued for publication
- **GIVEN** "Offer" is covered by a queued job publishing to "Preview"
- **WHEN** the editor views the page tree
- **THEN** the text of the indicator of "Offer" says it is queued for publication on "Preview"
