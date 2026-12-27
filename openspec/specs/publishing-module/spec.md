# publishing-module Specification

## Purpose

Gives editors a backend module with the page tree as navigation that shows a page and its subpages with their state on each target, counts and filters them by state, and publishes or removes them through the publication queue: the whole branch, or exactly the pages a filter lists.

## Requirements

### Requirement: Backend module with the page tree
The extension SHALL provide a backend module "Publish" in the Web group that shows the page tree as navigation. The module SHALL be available to admins and to backend users whose groups grant access to it, and only to users who may publish to at least one target. It SHALL act on the page selected in the page tree. When no page is selected, or the selected page belongs to no site with a usable target the user may publish to, the module SHALL say so and show no list.

#### Scenario: Editor opens the module
- **GIVEN** an editor whose group grants the module and the permission to publish to Preview
- **WHEN** the editor opens the module and selects the page "Services" in the page tree
- **THEN** the module shows the list for "Services" with the target Preview

#### Scenario: Page of a site without targets
- **GIVEN** a page of a site that has no usable target
- **WHEN** the editor selects it
- **THEN** the module says that the page's site has no target the editor may publish to, and shows no list

### Requirement: List of the subtree
For the selected page the module SHALL list the page and the pages below it down to a chosen depth: 1, 2, 3 or 4 levels, or all levels, with 1 level as default. It SHALL list only pages the user may see, in the order of the page tree, with their title and level, and SHALL show at most 100 rows at a time, with navigation to the further rows.

#### Scenario: Depth and paging
- **GIVEN** the page "Services" with 230 pages below it on all levels
- **WHEN** the editor chooses all levels
- **THEN** the module lists "Services" and the first 99 pages below it and offers the next rows

### Requirement: Pages that are never published
Folders, spacers and other page types that are never published SHALL NOT be listed, but the pages below them SHALL be, at their level as in the page tree.

#### Scenario: Folder in the subtree
- **GIVEN** a folder below "Services" with 3 pages in it
- **WHEN** the module lists "Services" with all levels
- **THEN** the 3 pages are listed and the folder is not

### Requirement: Language of the list
The module SHALL list the pages in the default language or, when the editor chooses one language of the site, their translations in that language. Pages without a translation in the chosen language SHALL NOT be listed then.

#### Scenario: Translations
- **GIVEN** the page "Services" with 12 subpages of which 5 have an English translation, and "Services" itself has one
- **WHEN** the editor chooses English
- **THEN** the module lists the 6 English pages

### Requirement: State per page and target
Each row SHALL show, for each usable target of the site the user may publish to, the page's state on that target as the page tree status derives it: not published, published, edited since publication, failed, queued for publication or for removal, or waiting for its start time. A failed state SHALL show the reason of the last attempt. A page on the target SHALL show the time of its last successful publication there. Showing the list SHALL NOT send requests to targets and SHALL NOT map pages.

#### Scenario: Edited page
- **GIVEN** a page published on Production yesterday and saved today
- **WHEN** the module lists it
- **THEN** its row shows "edited since publication" for Production, with yesterday's time of publication

#### Scenario: Failed page
- **GIVEN** a page whose last attempt on Preview was rejected by the target
- **WHEN** the module lists it
- **THEN** its row shows "failed" for Preview with the kind and message of the failure

### Requirement: Counts per target
Above the list the module SHALL show, for each target shown, how many of the listed pages, for the chosen depth and language and before any filter, are in each state.

#### Scenario: Counts
- **GIVEN** a subtree of 40 listed pages of which, on Production, 30 are published, 6 edited, 1 failed and 3 not published
- **WHEN** the module shows it
- **THEN** it shows these four numbers for Production

### Requirement: Filter by target and state
The module SHALL offer a filter by one target and one or more states. With a filter set, the list and its paging SHALL contain only the pages in one of the chosen states on that target. The filter SHALL be kept while the editor selects other pages in the tree.

#### Scenario: Edited or failed pages
- **GIVEN** the subtree of the counts example
- **WHEN** the editor filters Production by "edited since publication" and "failed"
- **THEN** the module lists the 7 pages in these states

### Requirement: Publish or remove with subpages
For each target shown, the module SHALL offer "Publish with subpages" and "Remove with subpages" for the selected page. Each SHALL open the same depth dialog as the entries of the context menu, with the depth chosen in the module preselected, and SHALL enqueue the same job. The permission and access checks of the queue SHALL apply.

#### Scenario: Publish with subpages
- **WHEN** the editor chooses "Publish with subpages" for Preview in the module and confirms 2 levels in the dialog
- **THEN** a job is enqueued exactly as from the context menu for 2 levels, and the toolbar item lists it

### Requirement: Publish the listed pages
With a filter on a target set, the module SHALL offer "Publish the listed pages" for that target. Confirming its dialog SHALL enqueue one publication job for that target with exactly the pages the filter lists on all rows, not only the rows shown, at the time of confirming, except those that cannot be offered for publishing. When no listed page can be offered, nothing SHALL be enqueued and the editor SHALL be told why.

#### Scenario: Republish edited pages only
- **GIVEN** the filter "edited since publication" on Production lists 6 pages
- **WHEN** the editor chooses "Publish the listed pages" and confirms
- **THEN** one job for Production with these 6 pages is enqueued, and no other page of the subtree is queued

#### Scenario: Listed state changed meanwhile
- **GIVEN** the filter lists 6 pages and another editor publishes 2 of them before the dialog is confirmed
- **WHEN** the editor confirms
- **THEN** the job covers the 4 pages still in the chosen states, and the notification says so

### Requirement: Dialog for the listed pages
Before enqueueing the listed pages, the module SHALL show a dialog that names how many pages the filter lists and how many of them would be left out because they cannot be offered for publishing, grouped by the reasons the depth dialog gives. The pages above the selected page that are not on the target SHALL be offered for inclusion as in the depth dialog.

#### Scenario: Hidden page among the listed
- **GIVEN** the filter lists 6 pages and one of them is hidden
- **WHEN** the editor chooses "Publish the listed pages"
- **THEN** the dialog says that 6 pages are listed and 1 is left out because it is hidden

### Requirement: The list shows the new state
After an action from the module, the editor SHALL see the outcome as a notification, and the list, the counts and the page tree SHALL show the queued state of the pages. While a listed page has a queued entry, the module SHALL refresh the list when the entry is sent, without the editor reloading.

#### Scenario: After enqueueing
- **WHEN** the editor enqueues a job of 6 pages from the module
- **THEN** the 6 rows show "queued for publication" for the target, and later their state after sending
