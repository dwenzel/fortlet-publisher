## ADDED Requirements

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
