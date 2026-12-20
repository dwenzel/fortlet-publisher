# Spec Delta

## ADDED Requirements

### Requirement: Publish button in the edit form
The header bar of the edit form of a page SHALL show a "Publish" button with one entry per usable target of the page's site that the editor may publish to. Each entry SHALL name the target and the page's state there: not published, published, edited since publication, or last attempt failed. Choosing an entry SHALL publish the page to that target.

#### Scenario: Two permitted targets
- **GIVEN** the editor may publish to "Preview" and "Production", and the page is published on "Preview" only
- **WHEN** the editor opens the page's edit form
- **THEN** the header bar shows "Publish" with the entries "Preview (published)" and "Production (not published)"

#### Scenario: Edited after publication
- **GIVEN** the page was published to "Preview" and saved afterwards
- **WHEN** the editor opens the page's edit form
- **THEN** the "Preview" entry says that the page was edited since its publication

### Requirement: Forms without publishing buttons
The Publish and Unpublish buttons SHALL appear only in the edit form of exactly one stored page in the default language. A page that is not publishable, a page of a site without usable targets, and an editor without permission for any target SHALL get no Publish button.

#### Scenario: Several records in one form
- **WHEN** the editor edits two pages at once, or a page translation, or a content element
- **THEN** no Publish or Unpublish button is shown

#### Scenario: Folder
- **WHEN** the editor opens the edit form of a folder in a site with targets
- **THEN** no Publish button is shown

#### Scenario: Editor without permission
- **WHEN** an editor without permission for any target opens the edit form of a page
- **THEN** neither button is shown

### Requirement: Unpublish button in the edit form
The header bar SHALL show a separate "Unpublish" button with one entry per permitted target on which the page is recorded as published. Choosing an entry SHALL remove the page from that target. If the page is published on no permitted target, the Unpublish button SHALL NOT be shown. The Unpublish button SHALL also be shown for a page that is no longer publishable, for example after it was hidden.

#### Scenario: Published on one target
- **GIVEN** the page is published on "Preview" and not on "Production"
- **WHEN** the editor opens the edit form
- **THEN** "Unpublish" offers only "Preview"

#### Scenario: Hidden after publication
- **GIVEN** the page is published on "Preview" and was hidden afterwards
- **WHEN** the editor opens the edit form
- **THEN** there is no Publish button, and "Unpublish" offers "Preview"

### Requirement: Unsaved changes are not published
When the form has unsaved changes, choosing a Publish or Unpublish entry SHALL NOT send a request; the editor SHALL be told to save the page first.

#### Scenario: Unsaved title
- **GIVEN** the editor changed the title and did not save
- **WHEN** the editor chooses "Publish" → "Preview"
- **THEN** nothing is sent, and a message asks the editor to save first

### Requirement: Edit form shows the new state
After a Publish or Unpublish action from the edit form, the editor SHALL see the outcome as a notification, and the edit form's buttons and the page tree SHALL show the page's new state.

#### Scenario: Publish from the edit form
- **WHEN** the editor publishes the saved page to "Production" from the edit form and it succeeds
- **THEN** a success notification is shown, the "Production" entry says published, and "Unpublish" offers "Production"
