# independent-items Specification

## Purpose

Publishing records that appear on many pages as independent items of the Fortlet server: which records are mapped as items, how slots refer to them, when they are sent, how editors publish and remove them on their own, and when they are removed from a target.

## Requirements

### Requirement: Records mapped as independent items
The mapping file SHALL be able to map the records of a table to an item type in a section `records`, keyed by table name, with data and slots as for content types. A record of such a table SHALL be published as an independent item with the id derived from its table and uid, also when it is reached through an included content element. Its name for editors SHALL be taken from the table's label field.

#### Scenario: Address records
- **GIVEN** the mapping file maps the table `tx_people` to the item type "contact" with the properties `name` and `email`
- **WHEN** a record of `tx_people` is published
- **THEN** the target holds an independent item of type "contact" with its name and email, and the id derived from `tx_people` and the record's uid

#### Scenario: Same id wherever it appears
- **GIVEN** the person "Ada" is shown on the pages "Team" and "Contact", once through an included element
- **WHEN** both pages are published
- **THEN** both refer to the same item id

### Requirement: References in slots
A relation slot SHALL be able to declare `independent: true`. Such a slot SHALL hold, in their order, references to the items of the related records, instead of embedded items. The related records SHALL be mapped by the `records` entry of their table. Related records of a table without an entry, and related records that are hidden, deleted, outside their time window or restricted to user groups, SHALL be left out and counted as content elements left out are.

#### Scenario: Contact element
- **GIVEN** the content type "contact" has the slot "people" fed from its field `records` with `independent: true`
- **WHEN** a page with a contact element relating "Ada" and "Grace" is published
- **THEN** the item of the element holds two references in "people", to the items of "Ada" and "Grace", in that order

#### Scenario: Hidden record
- **GIVEN** a contact element relates "Ada" and the hidden record "Grace"
- **WHEN** the page is published
- **THEN** "people" holds only the reference to "Ada", and the message counts one record left out because it is hidden

#### Scenario: Table without entry
- **GIVEN** a contact element relates a record of a table without an entry in `records`
- **WHEN** the page is published
- **THEN** the record is left out and counted as unmapped

### Requirement: Items are sent with the pages that refer to them
When a page is published to a target, every item it refers to that is not recorded as published on that target, or whose data differs from its last publication there, SHALL be sent before the page in the same batch request. An item whose data equals its last publication SHALL NOT be sent again. An item referred to by several pages of one batch request SHALL be sent once.

#### Scenario: First publication
- **WHEN** "Team", which refers to "Ada", is published to "Preview" and "Ada" was never published there
- **THEN** one batch request sends "Ada" and then "Team", and both are recorded as published on "Preview"

#### Scenario: Unchanged item
- **GIVEN** "Ada" is published on "Preview" and unchanged since
- **WHEN** "Contact", which also refers to "Ada", is published to "Preview"
- **THEN** only "Contact" is sent

#### Scenario: Changed item
- **GIVEN** "Ada" is published on "Preview" and her email address was changed since
- **WHEN** "Team" is published to "Preview"
- **THEN** "Ada" is sent with the new address before "Team"

#### Scenario: Rejected item
- **WHEN** "Team" is published and the target rejects "Ada"
- **THEN** the failure is recorded for "Ada", and the outcome of "Team" is the target's answer to the page, which names the reference that does not resolve

### Requirement: Pages are sent again with items the target lost
A page that refers to an item that had to be sent because the target did not hold it SHALL be sent as well, even if its own data is unchanged, because the target removed the reference with the item.

#### Scenario: Item removed from the target
- **GIVEN** "Team" is published on "Preview" and "Ada" was removed from "Preview" afterwards
- **WHEN** "Team" is sent again with a job and its own data is unchanged
- **THEN** "Ada" and "Team" are both sent

### Requirement: Publishing a record on its own
For a record of a table with an entry in `records`, the edit form's header bar and the record's context menu SHALL offer, for each usable target of the record's site that the editor may publish to, an entry to publish its item there and one to remove it, with the permission checks of pages. The record's site is the site its folder belongs to; records outside any site SHALL get no entries.

#### Scenario: Unmapped table
- **WHEN** the editor opens the edit form of a record of a table without an entry in `records`
- **THEN** the header bar offers no publishing entries

#### Scenario: Editor without permission
- **WHEN** an editor without permission for "Preview" opens the context menu of "Ada"
- **THEN** the menu offers no entry for "Preview"

### Requirement: A record is published without its pages
Publishing a record on its own SHALL send its item only. Pages that refer to it SHALL show the new version without being sent again.

#### Scenario: Publish a changed contact
- **GIVEN** "Ada" is published on "Preview" and her email address was changed since
- **WHEN** the editor chooses "Publish to Preview" in the edit form of "Ada"
- **THEN** the item of "Ada" is sent with the new address and recorded as published, and no page is sent

### Requirement: State of a record per target
The header bar of a record's edit form SHALL show, per target, whether its item is not published, published, edited since its publication, or failed in its last attempt, as for pages. A record SHALL count as edited when it, or a file or file reference field its item used, changed after the publication. Edits to records do not change the state of the pages that refer to them.

#### Scenario: Edited contact
- **GIVEN** "Ada" was published to "Preview" and edited afterwards
- **WHEN** the editor opens her edit form
- **THEN** the "Preview" entry says that the record was edited since its publication, and the page "Team" that refers to her shows no change

### Requirement: Items stay while records stay
An item SHALL stay on a target when no published page refers to it any more. Removing a page SHALL NOT remove the items it refers to. Removing an item SHALL remove it from the pages that refer to it on the target, as the Fortlet server does.

#### Scenario: Last reference gone
- **GIVEN** "Ada" is referred to only by "Team" on "Preview"
- **WHEN** "Team" is published without the reference, or removed
- **THEN** "Ada" is still on "Preview"

#### Scenario: Explicit removal
- **GIVEN** "Ada" is published on "Preview" and referred to by "Team"
- **WHEN** the editor chooses "Remove from Preview" for "Ada"
- **THEN** "Ada" is no longer on "Preview", her record for "Preview" is gone, and "Team" is delivered without her

### Requirement: Checking records mappings
The mapping check SHALL report, with their location, `records` entries for tables without TCA, item types the target does not define, `independent` on slots that are not fed from a relation, and `independent` slots inside a `records` entry, which this version does not support.

#### Scenario: Unknown table
- **WHEN** the mapping file maps the table `tx_missing`, which has no TCA
- **THEN** the check reports `records.tx_missing` as a table that does not exist
