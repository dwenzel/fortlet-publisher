## MODIFIED Requirements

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

