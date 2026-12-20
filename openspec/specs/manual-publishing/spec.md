# manual-publishing Specification

## Purpose

Lets editors publish a single page to a Fortlet target, or remove it there, from the context menu of the backend page tree, and tells them the outcome.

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
Choosing a publish entry SHALL map the page and publish it to the chosen target; choosing a remove entry SHALL remove the page from that target. Only this page SHALL be affected, not its subpages or content. The outcome SHALL be recorded as the publication status defines.

#### Scenario: Publish a page
- **WHEN** the editor chooses "Publish to Preview" for a page whose parent is on "Preview"
- **THEN** the page is on "Preview" afterwards and its publication is recorded for "Preview" only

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
