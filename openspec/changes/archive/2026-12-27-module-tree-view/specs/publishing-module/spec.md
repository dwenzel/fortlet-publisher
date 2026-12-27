## MODIFIED Requirements

### Requirement: List of the subtree
For the selected page the module SHALL show the page and the pages below it down to a chosen depth (1, 2, 3 or 4 levels, or all levels; 1 level by default) as a tree table: one row per page, in the order of the page tree, the selected page first. The title column SHALL show tree lines and indentation by level, as the backend's page tree overview does. The module SHALL show only pages the user may see. It SHALL NOT split the tree into pages of rows.

#### Scenario: Depth and paging
- **GIVEN** the page "Services" with 230 pages below it on all levels
- **WHEN** the editor chooses all levels
- **THEN** the module shows "Services" and all 230 pages below it in one tree, without pages of rows

#### Scenario: Tree of two levels
- **GIVEN** the page "Services" with the subpages "Offer" and "About us", and "Team" below "About us"
- **WHEN** the editor chooses 2 levels
- **THEN** the module shows "Services", below it "Offer" and "About us" joined by tree lines, and "Team" below "About us" one level further in

### Requirement: Pages that are never published
Folders, spacers, shortcuts and other page types that are never published SHALL be shown in the tree as dimmed structure rows, so that the pages below them keep their place in the tree. A structure row SHALL show no state, SHALL offer no action, and SHALL NOT be counted or be part of any action. A structure row SHALL be shown only when a page shown below it is listed.

#### Scenario: Folder in the subtree
- **GIVEN** a folder below "Services" with 3 pages in it
- **WHEN** the module shows "Services" with all levels
- **THEN** the folder is shown dimmed without states, the 3 pages below it are shown with their states, and the counts include the 3 pages but not the folder

#### Scenario: Empty folder
- **GIVEN** a folder below "Services" with nothing in it that could be published
- **WHEN** the module shows "Services" with all levels
- **THEN** the folder is not shown

### Requirement: Language of the list
The module SHALL list the pages in the default language or, when the editor chooses one language of the site, their translations in that language, each row with the translation's title and icon. A page without a translation in the chosen language SHALL NOT be listed; it SHALL be shown as a dimmed structure row only where translated pages are shown below it.

#### Scenario: Translations
- **GIVEN** the page "Services" with 12 subpages of which 5 have an English translation, and "Services" itself has one
- **WHEN** the editor chooses English
- **THEN** the module lists the 6 English pages, and the counts cover these 6

#### Scenario: Untranslated page with translated subpages
- **GIVEN** "About us" has no English translation and its subpage "Team" has one
- **WHEN** the editor chooses English with all levels
- **THEN** "About us" is shown dimmed with its default-language title and no states, and "Team" in English is listed below it

### Requirement: Filter by target and state
The module SHALL offer a filter by one target and one or more states. With a filter set, the module SHALL list only the pages in one of the chosen states on that target, with the pages above them shown as context rows. The filter SHALL be kept while the editor selects other pages in the tree.

#### Scenario: Edited or failed pages
- **GIVEN** the subtree of the counts example
- **WHEN** the editor filters Production by "edited since publication" and "failed"
- **THEN** the module lists the 7 pages in these states, with the pages above them that do not match shown dimmed


### Requirement: Publish the listed pages
With a filter on a target set, the module SHALL offer "Publish the listed pages" for that target, naming how many pages the filter lists in total. Confirming its dialog SHALL enqueue one publication job for that target with exactly the pages the filter lists at the time of confirming, including those beyond the shown rows, except those that cannot be offered for publishing. When none can be offered, nothing SHALL be enqueued and the editor SHALL be told why.

#### Scenario: Republish edited pages only
- **GIVEN** the filter "edited since publication" on Production lists 6 pages
- **WHEN** the editor chooses "Publish the listed pages (6)" and confirms
- **THEN** one job for Production with these 6 pages is enqueued, and no other page of the subtree is queued

#### Scenario: Listed state changed meanwhile
- **GIVEN** the filter lists 6 pages and another editor publishes 2 of them before the dialog is confirmed
- **WHEN** the editor confirms
- **THEN** the job covers the 4 pages still in the chosen states, and the notification says so

#### Scenario: More pages listed than shown
- **GIVEN** the filter lists 2,140 pages and the tree is cut at the row limit
- **WHEN** the editor looks at the target's actions
- **THEN** the action reads "Publish the listed pages (2,140)", and confirming enqueues all 2,140 pages that can be offered

## ADDED Requirements

### Requirement: Context rows of a filter
With a filter set, each page above a listed page, up to the selected page, that does not match the filter SHALL be shown as a dimmed context row. A context row SHALL show its states, SHALL offer no action, and SHALL NOT be counted or be part of "Publish the listed pages".

#### Scenario: Ancestor shown for context
- **GIVEN** "Team" below "About us" is edited on Production and "About us" is published there
- **WHEN** the editor filters Production by "edited since publication"
- **THEN** "About us" is shown dimmed above "Team", and "Publish the listed pages" covers "Team" but not "About us"

### Requirement: Page icons
Each row SHALL show the backend's icon for the page record, with the overlays the backend shows in its page tree: hidden, start or end time, hidden in menus, access restrictions, page type and the like. The icon SHALL carry the backend's descriptive text for the record (such as its id, "hidden" and its start and end time) as its title and as its accessible label, so the state stays readable without seeing the icon. A translation SHALL show the icon of the translated record.

#### Scenario: Hidden page with an end time
- **GIVEN** a hidden page with an end time below "Services"
- **WHEN** the module shows it
- **THEN** its row shows the page icon with the hidden overlay, and the icon's title and accessible label say that it is hidden and name the end time

### Requirement: Row limit
The module SHALL show at most 1,000 rows, cut in the order of the page tree. When the tree is cut, the module SHALL say how many pages the tree has and that the editor can choose fewer levels or a page further down to see the rest. The counts per target and the actions SHALL cover all pages, not only the shown rows.

#### Scenario: Large site
- **GIVEN** a site of 2,163 listed pages
- **WHEN** the editor selects the root page with all levels
- **THEN** the module shows the first 1,000 rows, a note "Showing 1,000 of 2,163 pages", and counts that add up to 2,163

### Requirement: Actions per page
For the filter's target, each listed page SHALL offer actions for that page alone: "Publish" when it is not on the target or its last attempt failed, "Unpublish" when it is published, and both when it was edited since publication. Context and structure rows SHALL offer none. The actions SHALL act as publishing or removing the page alone from the context menu does, with the same checks, and SHALL NOT affect subpages.

#### Scenario: Publish one page
- **GIVEN** "Offer" is edited since publication on Production, and the filter's target is Production
- **WHEN** the editor clicks "Publish" in the row of "Offer"
- **THEN** only "Offer" is published to Production, and its row shows "published"

#### Scenario: No action on context rows
- **GIVEN** the filter shows "About us" dimmed as context for "Team"
- **WHEN** the editor looks at the row of "About us"
- **THEN** it offers no action

### Requirement: Buttons of the page actions
The actions per page SHALL be icon buttons in an action column of the tree table, as the backend's record list shows its actions, with their text as title and as accessible label.

#### Scenario: Button text
- **WHEN** the editor points at the publish button of a row for Production
- **THEN** it shows the text "Publish to Production", which is also its accessible label

### Requirement: Unpublishing one page
"Unpublish" SHALL ask for confirmation before removing the page from the target. The confirmation SHALL name the page and the target, and SHALL say that its translations on that target are removed with a default-language page. When subpages of the page are still on the target, the confirmation SHALL say that the target refuses to remove a page with published subpages and SHALL point to "Remove with subpages"; the subpages SHALL NOT be removed by this action.

#### Scenario: Unpublish a page without published subpages
- **WHEN** the editor clicks "Unpublish" for "Offer" on Production and confirms
- **THEN** "Offer" is removed from Production, and its row shows "not published"

#### Scenario: Page with published subpages
- **GIVEN** "About us" and its subpage "Team" are published on Production
- **WHEN** the editor clicks "Unpublish" for "About us"
- **THEN** the confirmation says that Production refuses to remove a page whose subpages are still there and points to "Remove with subpages", and "Team" stays published

### Requirement: The view after a page action
After an action on one page, the editor SHALL see a notification naming the page, the target and the outcome, and the module SHALL show the same page, depth, language, filter and scroll position as before, with the new state of the page.

#### Scenario: Back to the same place
- **GIVEN** the editor has scrolled to row 400 of a filtered tree
- **WHEN** the editor publishes one page there
- **THEN** a notification names the page and the target, and the tree shows the same filter at the same position with the page's new state
