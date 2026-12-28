# page-tree-status Specification

## Purpose

Shows editors in the backend page tree, per page and target, whether a page is published, has been edited since, or failed to publish.

## Requirements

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

### Requirement: Status costs no requests to targets
Showing the page tree SHALL NOT send requests to any target and SHALL NOT map pages. The state SHALL be derived from the publication records and the page's last modification time. A page counts as edited since publication when it was modified after its last successful publication to that target.

#### Scenario: Target unreachable
- **GIVEN** the target "Preview" cannot be reached
- **WHEN** the editor views the page tree
- **THEN** the tree loads as usual and shows the recorded states

### Requirement: What counts as edited
A page SHALL count as edited since its publication on a target when its properties or any of its content elements, including nested and deleted ones, were saved after that publication, or when a file or file reference field that publication used changed afterwards (see file-changes). Other changes to records the content only refers to SHALL NOT count. A page that a queued job found unchanged on the target SHALL count from that check, as if it had been published then.

#### Scenario: Content edited after publication
- **GIVEN** "Team" was published to "Preview" and one of its content elements was changed afterwards
- **WHEN** the editor views the page tree
- **THEN** the indicator of "Team" says it was edited since its publication on "Preview"

#### Scenario: Content element deleted after publication
- **GIVEN** "Team" was published to "Preview" and one of its content elements was deleted afterwards
- **WHEN** the editor opens the Publish button of "Team"
- **THEN** the "Preview" entry says that the page was edited since its publication

#### Scenario: Image changed after publication
- **GIVEN** "Team" was published to "Preview" and the crop of an image on it was changed afterwards
- **WHEN** the editor views the page tree
- **THEN** the indicator of "Team" says it was edited since its publication on "Preview"

#### Scenario: Unchanged page sent with a job
- **GIVEN** "Team" was published to "Preview" and the metadata of its image changed afterwards in a field the mapping does not publish
- **WHEN** "Team" is sent to "Preview" with a job, which finds its data unchanged and sends no request
- **THEN** the indicator of "Team" says it is published on "Preview"

### Requirement: Waiting pages in the page tree
A page that waits for its start time on a target SHALL show the status indicator, and its text SHALL say that the page will be published on that target at its start time. The wait SHALL be shown as information unless another listed target has a more important state.

#### Scenario: Waiting page
- **GIVEN** "Campaign" waits on "Preview" for 1 March, 08:00
- **WHEN** the editor views the page tree
- **THEN** "Campaign" shows an indicator whose text says it will be published on "Preview" on 1 March, 08:00

### Requirement: Queued pages in the page tree
A page with a queued entry on a target SHALL show in the indicator's text that it is queued for publication or for removal on that target. When the entry is sent or cancelled, the page SHALL show its state from the publication records again.

#### Scenario: Queued for publication
- **GIVEN** "Offer" is covered by a queued job publishing to "Preview"
- **WHEN** the editor views the page tree
- **THEN** the text of the indicator of "Offer" says it is queued for publication on "Preview"

### Requirement: Records that need attention
The page tree SHALL show an indicator on a page or folder that holds records of `own` entries which, on a target of its site that the editor may publish to, are not published, were edited since their publication, or failed in their last attempt. Records of `withPages` entries SHALL NOT count. The indicator SHALL cost no requests to targets.

#### Scenario: Folder with new events
- **GIVEN** the folder "Events" holds 3 records of an `own` entry that are not on "Preview" and 1 edited since its publication there
- **WHEN** the editor views the page tree
- **THEN** "Events" shows a bar with the warning severity, whose text says that 3 records are not published and 1 record is edited since publication on "Preview"

#### Scenario: Folder of contacts
- **GIVEN** the folder "People" holds only records of a `withPages` entry, some of them on no target
- **WHEN** the editor views the page tree
- **THEN** "People" shows no indicator

### Requirement: Text and severity of the records indicator
The records indicator SHALL use the bar and the severities of the page indicator. When the page has its own indicator, there SHALL be one bar, and the more important state SHALL win. The text SHALL give, per target, the number of records in each state, after the page's own states.

#### Scenario: Published page holding a failed record
- **GIVEN** the page "Events" is published and unchanged on "Preview" and holds one record of an `own` entry whose last attempt failed there
- **WHEN** the editor views the page tree
- **THEN** "Events" shows one bar with the error severity, whose text says the page is published and 1 record failed on "Preview"
