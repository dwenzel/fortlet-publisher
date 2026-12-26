# manual-publishing Specification

## Purpose

Lets editors publish a single page to a Fortlet target, or remove it there, from the context menu of the backend page tree and from the header bar of the page's edit form, the page module and the list module, and tells them the outcome.

## Requirements

### Requirement: Context menu entries per target
The context menu of a page in the page tree SHALL offer, for each usable target of the page's site that the editor may publish to, an entry to publish the page to that target and an entry to remove it there. The entries SHALL be labelled with the target's label. Pages of a site without usable targets, and editors without permission for any target, SHALL get no entries. A page that is not publishable SHALL get no publish entry.

#### Scenario: Editor with permission for one of two targets
- **GIVEN** the site has the targets "Preview" and "Production" and the editor may publish only to "Preview"
- **WHEN** the editor opens the context menu of a publishable page
- **THEN** the menu offers "Publish to Preview" and "Remove from Preview", and nothing for "Production"

#### Scenario: Admin
- **WHEN** an admin opens the context menu of a publishable page of that site
- **THEN** the menu offers both entries for both targets

#### Scenario: Site without targets
- **WHEN** the editor opens the context menu of a page in a site without targets
- **THEN** the menu contains no publishing entries

#### Scenario: Folder
- **WHEN** the editor opens the context menu of a folder in a site with targets
- **THEN** the menu offers no publish entry for the folder

### Requirement: Publish or remove one page
Choosing a publish entry SHALL map the page and publish it to the chosen target, together with the independent items it refers to that are missing or changed on that target (see independent-items), in one request; choosing a remove entry SHALL remove the page from that target. Only this page and the items it refers to SHALL be affected, not its subpages or other content. Removing a page SHALL NOT remove the items it refers to. The outcome SHALL be recorded as the publication status defines.

#### Scenario: Publish a page
- **WHEN** the editor chooses "Publish to Preview" for a page whose parent is on "Preview"
- **THEN** the page is on "Preview" afterwards and its publication is recorded for "Preview" only

#### Scenario: Publish a page that refers to an item
- **GIVEN** the page "Team" refers to the contact "Ada", which is not on "Preview"
- **WHEN** the editor chooses "Publish to Preview" for "Team"
- **THEN** "Ada" and "Team" are on "Preview" afterwards and both publications are recorded

#### Scenario: Remove a page
- **WHEN** the editor chooses "Remove from Preview" for a published page without published subpages
- **THEN** the page is no longer on "Preview" and its record for "Preview" is gone

### Requirement: Permission is checked on the server
The publish and remove requests SHALL check, independently of the menu, that the editor is logged in to the backend, may publish to the target, and may see the page. A request that fails these checks SHALL be refused without contacting the target. Requests SHALL be protected against cross-site request forgery as other backend requests are.

#### Scenario: Request without permission
- **WHEN** an editor without permission for "Production" sends a publish request for "Production" directly
- **THEN** the request is refused, nothing is sent to the target and nothing is recorded

#### Scenario: Page the editor cannot see
- **WHEN** an editor sends a publish request for a page outside their page mounts
- **THEN** the request is refused

#### Scenario: Unknown target
- **WHEN** a publish request names a target the page's site does not configure
- **THEN** the request is refused

### Requirement: Feedback to the editor
After each request the editor SHALL see a notification that names the page and the target and says whether it succeeded. A failure SHALL say why: the page is not publishable, the target rejected the page (with the target's validation messages), the target refused the API key, the target could not be reached, or another error. The API key SHALL NOT appear in any message. After a request the page tree SHALL show the new status.

#### Scenario: Success
- **WHEN** publishing "Team" to "Preview" succeeds
- **THEN** a success notification names "Team" and "Preview"

#### Scenario: Parent not on the target
- **WHEN** the target rejects the page because its parent page is not stored there
- **THEN** an error notification names the page and the target and shows the target's message

#### Scenario: Target not reachable
- **WHEN** the target cannot be reached
- **THEN** an error notification says that "Preview" could not be reached, without the API key

#### Scenario: Page with published subpages
- **WHEN** the editor removes a page whose subpages are still on the target
- **THEN** an error notification shows the target's message and the page stays recorded as published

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
The Publish and Unpublish buttons SHALL appear only for exactly one stored page, in the default language or a translation in a language of the page's site. A page that is not publishable, a page of a site without usable targets, and an editor without permission for any target SHALL get no Publish button. A translation SHALL get entries only for targets that publish its language.

#### Scenario: Several records in one form
- **WHEN** the editor edits two pages at once, or a content element
- **THEN** no Publish or Unpublish button is shown

#### Scenario: Folder in the list module
- **WHEN** the editor selects a folder of a site with targets in the list module
- **THEN** no Publish button is shown

#### Scenario: Editor without permission
- **WHEN** an editor without permission for any target opens the edit form of a page
- **THEN** neither button is shown

#### Scenario: Translation and the languages of targets
- **GIVEN** only the target "Preview" publishes English
- **WHEN** the editor opens the edit form of an English page translation
- **THEN** the Publish button has the entry "Preview" only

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

### Requirement: Entries for a page with its subpages
For a page with subpages, the context menu SHALL offer, next to the entries for the page alone, an entry per permitted target to publish the page with its subpages, and one to remove it with its subpages. The Publish button and the Unpublish button of the header bar SHALL offer the same per target. The publish entry SHALL follow the same conditions as publishing the page alone; the remove entry SHALL be offered when the page or a page below it is published on that target or waits there.

#### Scenario: Context menu of a section
- **GIVEN** the page "Services" has subpages and the editor may publish to "Preview"
- **WHEN** the editor opens the context menu of "Services"
- **THEN** it offers "Publish to Preview", "Publish with subpages to Preview", "Remove from Preview" and "Remove with subpages from Preview"

#### Scenario: Page without subpages
- **WHEN** the editor opens the context menu of a page without subpages
- **THEN** it offers no entries with subpages

#### Scenario: Section published only below
- **GIVEN** "Services" is not on "Preview" but its subpage "Offer" is
- **WHEN** the editor opens the Unpublish button of "Services"
- **THEN** it offers "Preview" with subpages

### Requirement: Choosing the depth
Choosing an entry with subpages SHALL open a dialog to choose the depth: 1, 2, 3 or 4 levels below the page, or all levels. For the chosen depth the dialog SHALL show how many pages the job will cover and how many are left out, by reason. Confirming SHALL enqueue the job and tell the editor that it is queued and that the toolbar shows its progress; cancelling SHALL enqueue nothing.

#### Scenario: Confirm the dialog
- **WHEN** the editor chooses "Publish with subpages to Preview" for "Services", selects 2 levels and confirms
- **THEN** a job is queued and a notification says that 15 pages are queued for "Preview" and that the toolbar shows the progress

#### Scenario: Count changes with the depth
- **WHEN** the editor switches the depth in the dialog from 2 levels to all levels
- **THEN** the dialog shows the number of pages for all levels before the editor confirms

#### Scenario: Cancel the dialog
- **WHEN** the editor closes the dialog without confirming
- **THEN** no job is queued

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
