## ADDED Requirements

### Requirement: Records that need attention
The page tree SHALL show an indicator on a page or folder that holds records of `own` entries which, on a target of its site that the editor may publish to, are not published, were edited since their publication, or failed in their last attempt. Records of `withPages` entries SHALL NOT count. The indicator SHALL cost no requests to targets.

#### Scenario: Folder with new events
- **GIVEN** the folder "Events" holds 3 records of an `own` entry that are not on "Preview" and 1 edited since its publication there
- **WHEN** the editor views the page tree
- **THEN** "Events" shows a bar with the warning severity, whose text says that 3 records are not published and 1 record is edited since publication on "Preview"

#### Scenario: Folder of contacts
- **GIVEN** the folder "People" holds only records of a `withPages` entry, some of them on no target
- **WHEN** the editor views the page tree
- **THEN** "People" shows no indicator

### Requirement: Text and severity of the records indicator
The records indicator SHALL use the bar and the severities of the page indicator. When the page has its own indicator, there SHALL be one bar, and the more important state SHALL win. The text SHALL give, per target, the number of records in each state, after the page's own states.

#### Scenario: Published page holding a failed record
- **GIVEN** the page "Events" is published and unchanged on "Preview" and holds one record of an `own` entry whose last attempt failed there
- **WHEN** the editor views the page tree
- **THEN** "Events" shows one bar with the error severity, whose text says the page is published and 1 record failed on "Preview"
