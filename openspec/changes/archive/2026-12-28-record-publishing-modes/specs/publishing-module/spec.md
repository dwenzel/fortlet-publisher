## ADDED Requirements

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
