# Spec Delta

## ADDED Requirements

### Requirement: Publish button
The header bar of the edit form of a page, of the page module and of the list module SHALL show a "Publish" button with one entry per usable target of the page's site that the editor may publish to. Each entry SHALL name the target and the page's state there: not published, published, edited since publication, or last attempt failed. Choosing an entry SHALL publish the page to that target.

#### Scenario: Two permitted targets
- **GIVEN** the editor may publish to "Preview" and "Production", and the page is published on "Preview" only
- **WHEN** the editor opens the page's edit form
- **THEN** the header bar shows "Publish" with the entries "Preview (published)" and "Production (not published)"

#### Scenario: Edited after publication
- **GIVEN** the page was published to "Preview" and saved afterwards
- **WHEN** the editor opens the page's edit form
- **THEN** the "Preview" entry says that the page was edited since its publication

### Requirement: Which page the buttons act on
In the edit form the buttons SHALL act on the edited page. In the page module and the list module they SHALL act on the page selected in the page tree.

#### Scenario: Page module
- **WHEN** the editor selects the page "Team" in the page tree with the page module open
- **THEN** the header bar shows the buttons for "Team" with its states

#### Scenario: List module
- **WHEN** the editor selects the page "Team" in the page tree with the list module open
- **THEN** the header bar shows the buttons for "Team" with its states

#### Scenario: Other module
- **WHEN** the editor opens another backend module, for example the info module
- **THEN** no Publish or Unpublish button is shown

### Requirement: Views without publishing buttons
The Publish and Unpublish buttons SHALL appear only for exactly one stored page in the default language. A page that is not publishable, a page of a site without usable targets, and an editor without permission for any target SHALL get no Publish button.

#### Scenario: Several records in one form
- **WHEN** the editor edits two pages at once, or a page translation, or a content element
- **THEN** no Publish or Unpublish button is shown

#### Scenario: Folder in the list module
- **WHEN** the editor selects a folder of a site with targets in the list module
- **THEN** no Publish button is shown

#### Scenario: Editor without permission
- **WHEN** an editor without permission for any target opens the edit form of a page
- **THEN** neither button is shown

### Requirement: Unpublish button
The header bar SHALL show a separate "Unpublish" button with one entry per permitted target on which the page is recorded as published. Choosing an entry SHALL remove the page from that target. If the page is published on no permitted target, the Unpublish button SHALL NOT be shown. The Unpublish button SHALL also be shown for a page that is no longer publishable, for example after it was hidden.

#### Scenario: Published on one target
- **GIVEN** the page is published on "Preview" and not on "Production"
- **WHEN** the editor opens the edit form
- **THEN** "Unpublish" offers only "Preview"

#### Scenario: Hidden after publication
- **GIVEN** the page is published on "Preview" and was hidden afterwards
- **WHEN** the editor opens the page module for it
- **THEN** there is no Publish button, and "Unpublish" offers "Preview"

### Requirement: Unsaved changes are not published
In the edit form, when the form has unsaved changes, choosing a Publish or Unpublish entry SHALL NOT send a request; the editor SHALL be told to save the page first.

#### Scenario: Unsaved title
- **GIVEN** the editor changed the title and did not save
- **WHEN** the editor chooses "Publish" → "Preview"
- **THEN** nothing is sent, and a message asks the editor to save first

### Requirement: The view shows the new state
After a Publish or Unpublish action from one of the three views, the editor SHALL see the outcome as a notification, and the view's buttons and the page tree SHALL show the page's new state.

#### Scenario: Publish from the edit form
- **WHEN** the editor publishes the saved page to "Production" from the edit form and it succeeds
- **THEN** a success notification is shown, the "Production" entry says published, and "Unpublish" offers "Production"

#### Scenario: Unpublish from the page module
- **WHEN** the editor removes the page from "Preview" in the page module and it succeeds
- **THEN** a success notification is shown, and "Unpublish" no longer offers "Preview"
