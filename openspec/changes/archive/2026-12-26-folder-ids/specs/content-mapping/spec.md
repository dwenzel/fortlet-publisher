## ADDED Requirements

### Requirement: Folders and spacers give the page above
When a related page is a folder or a spacer, `id`, `ids` and converters built on them SHALL give the id of the nearest page above it that is not a folder or spacer, the parent of its subpages on the target. A hidden folder or spacer SHALL count as one that is not hidden. Without such a page in the site there SHALL be no id.

#### Scenario: Starting point in a folder
- **GIVEN** the page "Overview" holds a hidden folder "Archive" with a spacer "2026"
- **WHEN** a property maps the uids of the spacer and the folder as `ids` with `table: pages`
- **THEN** it holds the id of "Overview" once

#### Scenario: Folder below the root page
- **WHEN** a folder directly below the site's root page is mapped as `id` with `table: pages`
- **THEN** the value is the id of the root page
