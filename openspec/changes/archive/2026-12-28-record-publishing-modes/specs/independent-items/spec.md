## ADDED Requirements

### Requirement: Publishing mode per records entry
Each entry under `records` SHALL be able to declare `publish` with the value `withPages` or `own`. Without it, the entry SHALL count as `own`. A record of a `withPages` entry SHALL be on a target only while a published page there refers to it. A record of an `own` entry SHALL be published and removed by editors, on its own or with the records of its page, and SHALL stay on a target as long as its record is visible, whether pages refer to it or not.

#### Scenario: Contacts follow their pages
- **GIVEN** the mapping file maps `tx_people` with `publish: withPages`
- **WHEN** the mapping is read
- **THEN** records of `tx_people` are published with the pages that refer to them and removed when none does

#### Scenario: Entry without mode
- **GIVEN** the mapping file maps `tx_events` without `publish`
- **WHEN** the mapping is read
- **THEN** records of `tx_events` are treated as `own`

### Requirement: Unused items of pages are removed
When a job sends a page that no longer refers to an item of a `withPages` entry, or removes a page that referred to one, and no other published page on that target refers to the item afterwards, the same job SHALL remove the item from that target after the pages, and record the removal as a single removal is recorded. An item that a page sent later in the same job refers to again SHALL NOT be removed. Items of `own` entries SHALL NOT be removed because no page refers to them.

#### Scenario: Last page removed
- **GIVEN** "Ada" of a `withPages` entry is referred to only by "Team" on "Preview"
- **WHEN** a job removes "Team" from "Preview"
- **THEN** the job removes "Ada" from "Preview" after "Team", and her record for "Preview" is gone

#### Scenario: Reference dropped from a page
- **GIVEN** "Ada" of a `withPages` entry is referred to by "Team" and "Contact" on "Preview"
- **WHEN** "Team" is published without the reference
- **THEN** "Ada" stays on "Preview", because "Contact" still refers to her

#### Scenario: Own record without pages
- **GIVEN** the event "Summit" of an `own` entry is referred to only by "News" on "Preview"
- **WHEN** a job removes "News" from "Preview"
- **THEN** "Summit" stays on "Preview"

### Requirement: Updating a record that follows its pages
For a record of a `withPages` entry, the edit form's header bar and the context menu SHALL offer, per usable target the editor may publish to, only an entry to update its item, and only while the item is on that target and the record was edited since its publication. Updating SHALL send the item alone, as publishing a record on its own does.

#### Scenario: Contact that follows its pages
- **GIVEN** "Ada" of a `withPages` entry is published on "Preview" and her phone number was changed since
- **WHEN** the editor opens her edit form
- **THEN** the header bar offers "Update on Preview" and no entry to publish or remove her

#### Scenario: Unused contact that follows its pages
- **GIVEN** "Grace" of a `withPages` entry is on no target
- **WHEN** the editor opens her context menu
- **THEN** the menu offers no publishing entries

## MODIFIED Requirements

### Requirement: Publishing a record on its own
For a record of an `own` entry in `records`, the edit form's header bar and the context menu SHALL offer, per usable target of the record's site that the editor may publish to, an entry to publish its item there and one to remove it, with the permission checks of pages. Records of `withPages` entries get only the update entry. The record's site is the site its folder belongs to; records outside any site SHALL get no entries.

#### Scenario: Unmapped table
- **WHEN** the editor opens the edit form of a record of a table without an entry in `records`
- **THEN** the header bar offers no publishing entries

#### Scenario: Editor without permission
- **WHEN** an editor without permission for "Preview" opens the context menu of "Ada"
- **THEN** the menu offers no entry for "Preview"

### Requirement: Items stay while records stay
An item of an `own` entry SHALL stay on a target when no published page refers to it any more. Removing a page SHALL NOT remove the items of `own` entries it refers to; items of `withPages` entries SHALL follow the requirement on unused items of pages. Removing an item SHALL remove it from the pages that refer to it on the target, as the Fortlet server does.

#### Scenario: Last reference gone
- **GIVEN** the event "Summit" of an `own` entry is referred to only by "News" on "Preview"
- **WHEN** "News" is published without the reference, or removed
- **THEN** "Summit" is still on "Preview"

#### Scenario: Explicit removal
- **GIVEN** "Summit" of an `own` entry is published on "Preview" and referred to by "News"
- **WHEN** the editor chooses "Remove from Preview" for "Summit"
- **THEN** "Summit" is no longer on "Preview", its record for "Preview" is gone, and "News" is delivered without it

### Requirement: Checking records mappings
The mapping check SHALL report, with their location, `records` entries for tables without TCA, item types the target does not define, `independent` on slots that are not fed from a relation, `independent` slots inside a `records` entry, which this version does not support, and values of `publish` other than `withPages` and `own`. It SHALL name, as a notice that does not fail the check, every `records` entry without `publish`.

#### Scenario: Unknown table
- **WHEN** the mapping file maps the table `tx_missing`, which has no TCA
- **THEN** the check reports `records.tx_missing` as a table that does not exist

#### Scenario: Unknown mode
- **WHEN** the entry `records.tx_people` declares `publish: always`
- **THEN** the check reports `records.tx_people.publish` as a value that must be `withPages` or `own`

#### Scenario: Mode not chosen
- **WHEN** the entry `records.tx_people` has no `publish`
- **THEN** the check passes and names `records.tx_people` as published in the mode `own` by default
