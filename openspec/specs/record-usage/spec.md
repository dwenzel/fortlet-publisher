# record-usage Specification

## Purpose

Which pages use a record mapped as an independent item: in TYPO3, and on each target as published. The publisher records the references that published pages carry. The backend shows counts and page lists from this record and from TYPO3's reference index, and warns editors before a used record disappears.

## Requirements

### Requirement: References of published pages are recorded
When a page is published to a target, the publisher SHALL record, for that target, the independent items the page refers to, replacing what it recorded for the page before. When a page is removed from a target, its recorded references there SHALL be removed. When a page is not sent because its data is unchanged, its recorded references SHALL stay. The record SHALL cost no requests to targets.

#### Scenario: Page published
- **WHEN** "Team", which refers to "Ada" and "Grace", is published to "Preview"
- **THEN** the publisher holds that "Team" refers to "Ada" and "Grace" on "Preview"

#### Scenario: Reference dropped
- **GIVEN** "Team" was published to "Preview" with references to "Ada" and "Grace"
- **WHEN** "Team" is published again with a reference to "Ada" only
- **THEN** the publisher holds that "Team" refers to "Ada" only on "Preview"

### Requirement: Rebuilding the references
A console command SHALL rebuild, for a site and optionally one target, the recorded references of every page published there, by mapping each page as it would be sent, without sending anything. It SHALL report how many pages it read and how many references it recorded. Until the references of a target were rebuilt once or recorded by publishing after an update to this version, no item SHALL be removed there because no page refers to it, and the scheduled run SHALL say so in its report.

#### Scenario: After the update
- **GIVEN** 1,700 pages are published on "Preview" and the references were never recorded
- **WHEN** the command runs for the site and "Preview"
- **THEN** it reads 1,700 pages, records their references, and sends nothing

#### Scenario: Before the rebuild
- **GIVEN** the references on "Preview" were never rebuilt, and "Ada" of a `withPages` entry is on "Preview"
- **WHEN** a scheduled run finds no recorded page that refers to "Ada"
- **THEN** "Ada" stays on "Preview", and the report says that the references on "Preview" need to be rebuilt

### Requirement: Usage count per record
For a record of a mapped table, the backend SHALL show how many pages use it in TYPO3 and how many of those are published, per target. A page uses a record when one of its content elements relates to it, directly or through an element the page includes. Pages that are deleted SHALL NOT count; hidden pages SHALL count as not published. Translations SHALL count as their own pages. The count SHALL cost no requests to targets.

#### Scenario: Contact on many pages
- **GIVEN** "Ada" is related by contact elements on 12 pages, 9 of them published on "Preview"
- **WHEN** the editor looks at "Ada" in the Publish module with the target "Preview"
- **THEN** her row says "used on 12 pages, 9 published"

#### Scenario: Included element
- **GIVEN** "Ada" is related by a contact element on "Team", and "Contact" includes that element
- **WHEN** the usage of "Ada" is counted
- **THEN** both "Team" and "Contact" count

### Requirement: Pages that use a record
On request, the backend SHALL list the pages that use a record, paged, published pages first and then by title, each with its path, its state on the chosen target, and a link to open it in the Publish module.

#### Scenario: Open the list
- **GIVEN** "Ada" is used on 30 pages
- **WHEN** the editor opens the usage of "Ada"
- **THEN** the first 20 pages are listed, published ones first, and the editor can page to the remaining 10

### Requirement: Usage in the edit form
The edit form of a record of a mapped table SHALL show, for each target the editor may publish to, how many published pages there use the record, with the titles of up to five of them and a link to the full list.

#### Scenario: Contact in use
- **GIVEN** "Ada" is used by the published pages "Team" and "Contact" on "Preview"
- **WHEN** the editor opens her edit form
- **THEN** the form says that 2 published pages on "Preview" use her, and names "Team" and "Contact"

### Requirement: Warning when a used record is hidden or deleted
When an editor hides or deletes a record of a mapped table that published pages on a target use, the backend SHALL warn the editor after saving. The warning SHALL name up to five of those pages per target, give the number of the others, and say that the item will be removed from the target at the next scheduled run and that the pages will be shown without it. A record that no published page uses SHALL cause no warning.

#### Scenario: Hide a used contact
- **GIVEN** "Ada" is used by the published pages "Team" and "Contact" on "Preview"
- **WHEN** the editor hides "Ada"
- **THEN** a warning names "Team" and "Contact" on "Preview" and says that "Ada" will be removed from "Preview" at the next scheduled run

#### Scenario: Delete an unused contact
- **GIVEN** no published page uses "Grace"
- **WHEN** the editor deletes "Grace"
- **THEN** no warning is shown
