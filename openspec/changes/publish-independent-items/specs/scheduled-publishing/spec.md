## ADDED Requirements

### Requirement: Items of records that are gone are removed
A run SHALL remove from a target every independent item whose record was deleted or hidden, whose end time was reached, or whose table no longer has an entry in the site's mapping file. It SHALL send these removals in the batch requests of that target, after the publications, and record them as a single removal is recorded. The report SHALL show the number of removed items per site and target.

#### Scenario: Deleted contact
- **GIVEN** the contact "Ada" is published on `preview` and was deleted in TYPO3
- **WHEN** the command runs
- **THEN** "Ada" is removed from `preview`, her record for `preview` is gone, and the report shows 1 removed item for `preview`

#### Scenario: Hidden contact
- **GIVEN** the contact "Grace" is published on `preview` and was hidden
- **WHEN** the command runs
- **THEN** "Grace" is removed from `preview`

#### Scenario: Contact no page refers to
- **GIVEN** the contact "Ada" is published on `preview`, visible, and no page refers to her any more
- **WHEN** the command runs
- **THEN** nothing is sent for "Ada"
