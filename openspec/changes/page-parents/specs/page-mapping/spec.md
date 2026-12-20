## ADDED Requirements

### Requirement: Pages above a page
A page SHALL be publishable only if no page between it and the site's root page is hidden or of a type that is not published. Folders and spacers SHALL be skipped in this check, whether hidden or not. Otherwise the mapping SHALL report that the page is not publishable, naming the page above it that is in the way, and nothing SHALL be sent.

#### Scenario: Page below a hidden folder
- **GIVEN** the visible page "Event" below the hidden folder "Landing pages"
- **WHEN** "Event" is mapped
- **THEN** a page document is produced

#### Scenario: Page below a hidden page
- **GIVEN** the visible page "Archive 2020" below the hidden page "Archive"
- **WHEN** "Archive 2020" is mapped
- **THEN** the mapping reports that the page is below the hidden page "Archive", and nothing is sent

#### Scenario: Page below a shortcut
- **GIVEN** the page "Job offer" below the shortcut "Careers"
- **WHEN** "Job offer" is mapped
- **THEN** the mapping reports that the page is below "Careers", whose page type is not published, and nothing is sent

## MODIFIED Requirements

### Requirement: Page structure
The page document SHALL contain the page's Fortlet id, its name (the page title), and its slug, the last path segment of the page's URL path. The root page of the site SHALL be sent with an empty slug and marked as root; every other page SHALL carry the Fortlet id of its parent: the nearest page above it that is not a folder or spacer. The document SHALL NOT contain TYPO3 field names, uids or record types.

#### Scenario: Subpage
- **GIVEN** the page "Team" with the URL path `/about/team` below the page "About"
- **WHEN** "Team" is mapped
- **THEN** the document has the slug `team` and as parent the Fortlet id of "About", and no root flag

#### Scenario: Page below a folder
- **GIVEN** the page "Event" with the URL path `/event` in the folder "Landing pages", which lies directly below the root page
- **WHEN** "Event" is mapped
- **THEN** the document has the slug `event` and as parent the Fortlet id of the root page

#### Scenario: Page below a folder in a folder
- **GIVEN** the page "Offer" with the URL path `/about/offer` in the folder "Campaigns" inside the folder "Drafts", below the page "About"
- **WHEN** "Offer" is mapped
- **THEN** the document has as parent the Fortlet id of "About"

#### Scenario: Slug the target does not accept
- **WHEN** the last path segment of a page contains characters other than lowercase letters, digits, `-` and `_`
- **THEN** the mapping reports that the page's URL path cannot be published, and nothing is sent
