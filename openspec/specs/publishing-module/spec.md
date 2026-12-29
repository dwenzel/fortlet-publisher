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
Folders, spacers, link pages and other page types that are never published SHALL be shown in the tree as dimmed structure rows, so that the pages below them keep their place in the tree. A structure row SHALL show no state, SHALL offer no action, and SHALL NOT be counted or be part of any action. A structure row SHALL be shown only when a page shown below it is listed.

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

### Requirement: State per page and target
Each row SHALL show, in a column headed "Status", the page's state on the filter's target only, as the page tree status derives it, including queued and waiting. Each state SHALL be an icon with its text as title and for assistive technology; a failed state's text SHALL name the reason. Showing the list SHALL NOT send requests to targets and SHALL NOT map pages.

#### Scenario: Edited page
- **GIVEN** a page published on Production yesterday and saved today
- **WHEN** the module lists it with Production chosen as the target
- **THEN** its row shows "edited since publication" for Production, with yesterday's time of publication

#### Scenario: Failed page
- **GIVEN** a page whose last attempt on Preview was rejected by the target
- **WHEN** the module lists it with Preview chosen as the target
- **THEN** its row shows "failed" for Preview with the kind and message of the failure

#### Scenario: Two targets
- **GIVEN** the user may publish to Preview and Production
- **WHEN** the module lists pages with Preview chosen as the target
- **THEN** the table has one "Status" and one "Published" column, both for Preview, and the cards above still count the pages of both targets

### Requirement: Counts per target
Above the list the module SHALL show, for each target shown, how many of the listed pages, for the chosen depth and language and before any filter, are in each state.

#### Scenario: Counts
- **GIVEN** a subtree of 40 listed pages of which, on Production, 30 are published, 6 edited, 1 failed and 3 not published
- **WHEN** the module shows it
- **THEN** it shows these four numbers for Production

### Requirement: Filter by target and state
The module SHALL offer a filter by one target and one or more states. With a filter set, the module SHALL list only the pages in one of the chosen states on that target, with the pages above them shown as context rows. The filter SHALL be kept while the editor selects other pages in the tree.

#### Scenario: Edited or failed pages
- **GIVEN** the subtree of the counts example
- **WHEN** the editor filters Production by "edited since publication" and "failed"
- **THEN** the module lists the 7 pages in these states, with the pages above them that do not match shown dimmed

### Requirement: Publish or remove with subpages
For each target shown, the module SHALL offer "Publish with subpages" and "Remove with subpages" for the selected page. Each SHALL open the same depth dialog as the entries of the context menu, with the depth chosen in the module preselected, and SHALL enqueue the same job. The permission and access checks of the queue SHALL apply.

#### Scenario: Publish with subpages
- **WHEN** the editor chooses "Publish with subpages" for Preview in the module and confirms 2 levels in the dialog
- **THEN** a job is enqueued exactly as from the context menu for 2 levels, and the toolbar item lists it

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

### Requirement: Context rows of a filter
With a filter set, each page above a listed page, up to the selected page, that does not match the filter SHALL be shown as a dimmed context row. A context row SHALL show its states, SHALL offer no action, and SHALL NOT be counted or be part of "Publish the listed pages".

#### Scenario: Ancestor shown for context
- **GIVEN** "Team" below "About us" is edited on Production and "About us" is published there
- **WHEN** the editor filters Production by "edited since publication"
- **THEN** "About us" is shown dimmed above "Team", and "Publish the listed pages" covers "Team" but not "About us"

### Requirement: Page icons
Each row SHALL show the backend's icon for the page record, with the overlays the backend shows in its page tree, and the backend's descriptive text for the record as the icon's title and accessible label. A translation SHALL show the icon of the translated record. When the user may edit the page, the icon SHALL open the backend's context menu for it, as in the page tree overview. The title SHALL be plain text.

#### Scenario: Hidden page with an end time
- **GIVEN** a hidden page with an end time below "Services"
- **WHEN** the module shows it
- **THEN** its row shows the page icon with the hidden overlay, and the icon's title and accessible label say that it is hidden and name the end time

#### Scenario: Context menu
- **WHEN** an editor who may edit "Offer" clicks its icon
- **THEN** the backend's context menu for "Offer" opens, and the title "Offer" is not a link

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
The actions per page SHALL be a group of icon-only buttons in the last column, as the backend's record list shows its actions, each with its text as title and as accessible label. The icon for unpublishing SHALL NOT be the one for deleting. The column SHALL have no visible heading.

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

### Requirement: Time of publication
The module SHALL show the time of the page's last successful publication on the filter's target in its own column headed "Published", in the backend's date and time format, and SHALL leave it empty when the page is not on the target.

#### Scenario: Published page
- **GIVEN** "Offer" was published on Production on 27 December 2026 at 10:30
- **WHEN** the module lists it with Production chosen as the target
- **THEN** the "Published" column for Production shows that date and time, and the state column shows only the state

### Requirement: Pages that cannot be published
When a page offers "Publish" but cannot be published (for example, because it is hidden or its end time has passed), the publish button SHALL be shown deactivated, with the reason as its title and accessible label, and SHALL do nothing. "Unpublish" SHALL stay available when the page is on the target.

#### Scenario: Hidden page that is still on the target
- **GIVEN** "Archive" is hidden, published on Preview, and edited since
- **WHEN** the module lists it for Preview
- **THEN** its publish button is deactivated with the text "Hidden pages are not published.", and its unpublish button is available

### Requirement: Records of the selected page
When the selected page or folder holds records of tables with an entry in the site's mapping under `records`, the module SHALL list them below the pages, one table per mapped table, headed by the table's title and the item's publishing mode. Records of tables without an entry SHALL NOT be listed.

#### Scenario: Folder of contacts
- **GIVEN** the folder "People" holds 120 records of `tx_people`, which the mapping maps
- **WHEN** the editor selects "People" in the module
- **THEN** the module shows a table "People" with the first 50 contacts and paging to the others

#### Scenario: Records on an ordinary page
- **GIVEN** the page "Events" holds 3 records of a mapped table and 2 subpages
- **WHEN** the editor selects "Events"
- **THEN** the module shows the pages and, below them, the 3 records

#### Scenario: Unmapped table
- **GIVEN** the folder "People" also holds records of a table without an entry in `records`
- **WHEN** the editor selects "People"
- **THEN** those records are not listed

### Requirement: Order, paging and filter of records
The module SHALL list only records in the default language that the user may see, ordered by their label, with 50 rows per table and paging beyond. The filter by target and state SHALL apply to the records as to pages. The depth SHALL NOT apply, since only the records of the selected page or folder are listed.

#### Scenario: Filter on edited records
- **GIVEN** the folder "People" holds 120 contacts, 4 of them edited since their publication on "Preview"
- **WHEN** the editor filters by "Preview" and "edited since publication"
- **THEN** the table "People" lists these 4 contacts without paging

### Requirement: State and usage per record
Each record row SHALL show the record's label, its state per target as page rows show it, and its usage count for the filter's target, or for each target without a filter. The usage count SHALL open the list of pages that use the record.

#### Scenario: Edited contact
- **GIVEN** "Ada" was published to "Preview" and edited afterwards, and 9 of the 12 pages using her are published there
- **WHEN** the editor views the folder with the filter's target "Preview"
- **THEN** the row of "Ada" shows "edited since publication" and "used on 12 pages, 9 published"

### Requirement: Actions per record
For the filter's target, each record of an `own` entry SHALL offer the actions of a page alone: "Publish" when it is not on the target or its last attempt failed, "Unpublish" when it is published, and both when it was edited since publication. The actions SHALL use the buttons of the page actions and act as the entries of the record's edit form do, with the same checks.

#### Scenario: Unused own record
- **GIVEN** the event "Summit" of an `own` entry is on no target and no page uses it
- **WHEN** the editor views its folder with the filter's target "Preview"
- **THEN** the row of "Summit" offers "Publish"

### Requirement: Actions for records that follow their pages
Each record of a `withPages` entry SHALL offer only "Update", and only when it is on the filter's target and was edited since publication. It SHALL act as the update entry of the record's edit form does.

#### Scenario: Edited contact on the target
- **GIVEN** "Ada" of a `withPages` entry is on "Preview" and was edited since
- **WHEN** the editor views her folder with the filter's target "Preview"
- **THEN** the row of "Ada" offers "Update" only

#### Scenario: Contact that follows its pages
- **GIVEN** "Grace" of a `withPages` entry is on no target
- **WHEN** the editor views her folder with the filter's target "Preview"
- **THEN** the row of "Grace" offers no action

### Requirement: Publish the records of a page
When the selected page or folder holds records of `own` entries, the module SHALL offer, for the filter's target, "Publish the listed records", naming how many records of `own` entries the filter lists in total. Confirming its dialog SHALL enqueue one job for that target with exactly these records, except those that cannot be published, which the dialog SHALL count by reason. Records of `withPages` entries SHALL NOT be offered.

#### Scenario: Publish a folder of events
- **GIVEN** the folder "Events" holds 40 records of an `own` entry, 38 of them not on "Preview" and 2 hidden, and the filter lists the states "not published" on "Preview"
- **WHEN** the editor chooses "Publish the listed records (40)"
- **THEN** the dialog says that 2 are left out because they are hidden, and confirming enqueues one job with the 38 others

### Requirement: Shortcuts in the module
Shortcut pages SHALL be shown as pages, with their state and actions, and SHALL be counted and be part of actions like other pages.

#### Scenario: Shortcut in the subtree
- **GIVEN** the shortcut "Careers" below "Services" with 2 pages below it, none of them on the target
- **WHEN** the module shows "Services" with all levels
- **THEN** "Careers" is shown as not published with its actions, and the counts include "Careers" and the 2 pages
