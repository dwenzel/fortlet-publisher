# fortlet-ids Specification

## Purpose

Gives every TYPO3 record that is published a stable Fortlet id, so that publishing it again, to any target, addresses the same page or item, without storing ids in the records.

## Requirements

### Requirement: Ids are derived from the site namespace and the record
The Fortlet id of a record SHALL be the UUID version 5 of the site's `fortletIdNamespace` and the name `<table>:<uid>`, where uid is the record's live uid. Equal inputs SHALL always give the same id; the id SHALL NOT depend on the target.

#### Scenario: Same record, same id
- **WHEN** the id of the page with uid 42 of a site is derived twice
- **THEN** both ids are equal

#### Scenario: Same id on every target
- **WHEN** a page is published to `preview` and to `production` of the same site
- **THEN** both targets receive the same id

#### Scenario: Different tables
- **WHEN** the ids of the page with uid 42 and of the content element with uid 42 are derived
- **THEN** they differ

#### Scenario: Known value
- **GIVEN** the namespace `3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10`
- **WHEN** the id of the name `pages:42` is derived
- **THEN** it equals the UUID version 5 of that namespace and name as defined in RFC 9562

### Requirement: Ids are independent of the installation
Two sites, or two installations, with different namespaces SHALL derive different ids for the same table and uid. Sites with the same namespace SHALL derive the same ids, so that a copy of an installation keeps addressing the same pages and items as long as it keeps the namespace.

#### Scenario: Different namespaces
- **WHEN** the id of `pages:42` is derived for two sites with different namespaces
- **THEN** the ids differ

### Requirement: Translations and workspace versions
A translated record SHALL get the id derived from its own uid. A workspace version of a record SHALL get the id of its live record, so that publishing from a workspace addresses the same page or item as publishing the live version.

#### Scenario: Translation
- **WHEN** the ids of a page and of its translation are derived
- **THEN** they differ, and each is derived from that record's own uid

#### Scenario: Workspace version
- **GIVEN** a workspace version with uid 1001 of the live page with uid 42
- **WHEN** the id of the workspace version is derived
- **THEN** it equals the id of the page with uid 42

### Requirement: Published ids can be looked up
For every record that was published to a target, the extension SHALL be able to find the record from its Fortlet id, using the publication record, so that answers of a target that name an id can be related to the TYPO3 record.

#### Scenario: Lookup of a published page
- **GIVEN** the page with uid 42 was published to `preview` with the id `X`
- **WHEN** the record for `X` and `preview` is looked up
- **THEN** the result is the page with uid 42

#### Scenario: Unknown id
- **WHEN** an id that was never published to the target is looked up
- **THEN** no record is found
