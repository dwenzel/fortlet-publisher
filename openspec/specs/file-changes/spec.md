# file-changes Specification

## Purpose

Recognising that a published page's files changed after its publication: which files and file reference fields a publication used, and which changes to them make the page count as edited. Editors still decide when to publish again.

## Requirements

### Requirement: Files a publication used
When a page is published to a target, the files whose addresses its data contains and the file reference fields its data was read from SHALL be recorded with that publication, replacing those of an earlier publication. This SHALL include what the page, its content elements, records published with them and data mapped from other records use, and files linked in rich text and link fields.

#### Scenario: Image of a content element
- **GIVEN** a content element of "Team" shows the image "team.jpg" through a file reference
- **WHEN** "Team" is published to "Preview"
- **THEN** the publication of "Team" on "Preview" records the file "team.jpg" and the element's image field

#### Scenario: File linked in a text
- **GIVEN** a text on "Team" links to the file "report.pdf"
- **WHEN** "Team" is published to "Preview"
- **THEN** the publication records the file "report.pdf"

#### Scenario: Image of another record
- **GIVEN** the mapping publishes the related records of an element of "Team", and one of them has an image
- **WHEN** "Team" is published to "Preview"
- **THEN** the publication records that record's image field and its file

### Requirement: Recorded files follow the publication
A page that a queued job finds unchanged on the target, and does not send again, SHALL have its files and fields recorded as if it had been published. Removing the page from the target SHALL clear them.

#### Scenario: Removed page
- **GIVEN** "Team" was published to "Preview" with the image "team.jpg"
- **WHEN** "Team" is removed from "Preview" and the metadata of "team.jpg" changes afterwards
- **THEN** "Team" is shown as not published on "Preview"

### Requirement: Changes to files count as edits
A published page SHALL count as edited on a target when, after its publication there:
- a file reference of a recorded field was added, changed (for example its crop or alternative text) or deleted;
- the metadata of a recorded file in the default language was changed;
- a recorded file was replaced, renamed, moved, had its contents changed, or was removed.

#### Scenario: Image cropped again
- **GIVEN** "Team" was published to "Preview" with the image of a content element
- **WHEN** an editor changes the crop of that image in the content element
- **THEN** "Team" is shown as edited on "Preview"

#### Scenario: Alternative text changed in the file list
- **GIVEN** "Team" was published to "Preview" with the image "team.jpg"
- **WHEN** an editor changes the alternative text of "team.jpg" in its metadata
- **THEN** "Team" is shown as edited on "Preview"

#### Scenario: File replaced
- **GIVEN** "Team" was published to "Preview" with a link to "report.pdf"
- **WHEN** an editor replaces "report.pdf" with a new version
- **THEN** "Team" is shown as edited on "Preview"

#### Scenario: Image added to a related record
- **GIVEN** "Team" was published to "Preview" with a related record whose image field was recorded
- **WHEN** an editor adds a second image to that record
- **THEN** "Team" is shown as edited on "Preview"

#### Scenario: File used elsewhere
- **GIVEN** "Team" was published to "Preview" and does not use "logo.svg"
- **WHEN** an editor changes the metadata of "logo.svg"
- **THEN** "Team" is still shown as published on "Preview"

### Requirement: Translations of file metadata
Changes to translations of file metadata SHALL NOT make a page count as edited.

#### Scenario: Translated alternative text
- **GIVEN** "Team" was published to "Preview" with the image "team.jpg"
- **WHEN** an editor changes the German translation of the metadata of "team.jpg"
- **THEN** "Team" is still shown as published on "Preview"

### Requirement: Marked, not republished
A change to a file SHALL only change the status of the pages that use it. It SHALL NOT publish, queue or remove any page, and SHALL NOT change the edit times of pages, content elements or other records.

#### Scenario: Editor decides
- **GIVEN** "Team" and "Jobs" were published to "Preview" with the image "team.jpg"
- **WHEN** an editor changes the metadata of "team.jpg"
- **THEN** both pages are shown as edited on "Preview", and nothing is sent to "Preview" until an editor publishes them

### Requirement: Publications without recorded files
A page published before files were recorded SHALL keep its status by its own and its content's changes only, until it is published again.

#### Scenario: Older publication
- **GIVEN** "Team" was published to "Preview" before files were recorded
- **WHEN** an editor changes the metadata of an image on "Team"
- **THEN** "Team" is still shown as published on "Preview", and changes to its files count after its next publication
