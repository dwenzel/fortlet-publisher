## ADDED Requirements

### Requirement: Pages above that are not on the target
When the editor publishes a page with its subpages, the depth dialog SHALL name the pages above it, up to the first one that is on the target, that are not on the target according to the publisher's records. It SHALL offer to include them; when included, they SHALL be queued in the same job and sent before the page, nearest last. Pages above that cannot be published SHALL be named with their reason, and then nothing is offered.

#### Scenario: Section below an unpublished page
- **GIVEN** "Archive" lies below "Infocenter", which is not on "Preview", and the root page is
- **WHEN** the editor opens the dialog to publish "Archive" with its subpages to "Preview"
- **THEN** the dialog names "Infocenter" as not on "Preview" and offers to include it

#### Scenario: Including the pages above
- **WHEN** the editor includes "Infocenter" and confirms
- **THEN** one job is queued that sends "Infocenter" before "Archive" and its subpages

#### Scenario: Page above that is hidden
- **GIVEN** "Infocenter" is hidden
- **WHEN** the editor opens the dialog for "Archive"
- **THEN** the dialog names "Infocenter" as hidden and offers nothing to include

#### Scenario: All pages above on the target
- **WHEN** every page above "Archive" is on "Preview"
- **THEN** the dialog shows no such note
