## MODIFIED Requirements

### Requirement: Publishable pages
Only the live version of a page SHALL be published, in the default language or a language of the target. A page SHALL be publishable only if it is not a link, mount point, backend section, spacer, folder or recycler page, is not hidden or deleted, and belongs to a site with an id namespace; a shortcut is sent as a redirect page (`shortcut-pages`). For any other page the mapping SHALL report why it is not publishable, and nothing SHALL be sent.

#### Scenario: Standard page
- **WHEN** a visible standard page of a site with an id namespace is mapped
- **THEN** a page document is produced

#### Scenario: Page type added by the installation
- **WHEN** a visible page of a page type the installation defines is mapped
- **THEN** a page document is produced

#### Scenario: Shortcut
- **WHEN** a visible shortcut page whose target can be determined is mapped
- **THEN** a redirect page document is produced

#### Scenario: Link page
- **WHEN** a link page is mapped
- **THEN** the mapping reports that the page type is not published

#### Scenario: Folder
- **WHEN** a folder is mapped
- **THEN** the mapping reports that the page type is not published, and no document is produced

#### Scenario: Hidden page
- **WHEN** a hidden page is mapped
- **THEN** the mapping reports that hidden pages are not published

#### Scenario: Page outside a site
- **WHEN** a page that belongs to no site is mapped
- **THEN** the mapping reports that the page belongs to no site

#### Scenario: Translation for a target of its language
- **GIVEN** a target that publishes English
- **WHEN** a visible English translation of a visible standard page is mapped for that target
- **THEN** a page document is produced

### Requirement: Pages above a page
A page SHALL be publishable only if no page between it and the site's root page is hidden, outside its start and end time, or of a type that is not published. Folders and spacers SHALL be skipped in this check, whether hidden or not; shortcuts SHALL count as pages of a published type. Otherwise the mapping SHALL report that the page is not publishable, naming the page above it that is in the way, and nothing SHALL be sent.

#### Scenario: Page below a hidden folder
- **GIVEN** the visible page "Event" below the hidden folder "Landing pages"
- **WHEN** "Event" is mapped
- **THEN** a page document is produced

#### Scenario: Page below a hidden page
- **GIVEN** the visible page "Archive 2020" below the hidden page "Archive"
- **WHEN** "Archive 2020" is mapped
- **THEN** the mapping reports that the page is below the hidden page "Archive", and nothing is sent

#### Scenario: Page below an ended page
- **GIVEN** the page "Conditions" below the page "Offer", which ended on 31 May
- **WHEN** "Conditions" is mapped after that time
- **THEN** the mapping reports that the page is below "Offer", which ended on 31 May, and nothing is sent

#### Scenario: Page below a shortcut
- **GIVEN** the page "Job offer" below the visible shortcut "Careers"
- **WHEN** "Job offer" is mapped
- **THEN** a page document is produced with the Fortlet id of "Careers" as parent and a path below the slug of "Careers"

#### Scenario: Page below a hidden shortcut
- **GIVEN** the page "Job offer" below the hidden shortcut "Careers"
- **WHEN** "Job offer" is mapped
- **THEN** the mapping reports that the page is below the hidden page "Careers", and nothing is sent

#### Scenario: Page below a link page
- **GIVEN** the page "Terms" below the link page "Partner"
- **WHEN** "Terms" is mapped
- **THEN** the mapping reports that the page is below "Partner", whose page type is not published, and nothing is sent
