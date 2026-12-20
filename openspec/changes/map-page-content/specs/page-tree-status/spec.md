# Spec Delta

## ADDED Requirements

### Requirement: What counts as edited
A page SHALL count as edited since its publication on a target when its properties or any of its content elements, including nested and deleted ones, were saved after that publication. Changes to records the content only refers to SHALL NOT count.

#### Scenario: Content edited after publication
- **GIVEN** "Team" was published to "Preview" and one of its content elements was changed afterwards
- **WHEN** the editor views the page tree
- **THEN** the indicator of "Team" says it was edited since its publication on "Preview"

#### Scenario: Content element deleted after publication
- **GIVEN** "Team" was published to "Preview" and one of its content elements was deleted afterwards
- **WHEN** the editor opens the Publish button of "Team"
- **THEN** the "Preview" entry says that the page was edited since its publication
