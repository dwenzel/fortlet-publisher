# page-mapping Specification

## Purpose

Defines how a TYPO3 page becomes the page document sent to a Fortlet target: which pages are publishable and which fields the document contains.

## Requirements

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

### Requirement: Metadata and locale
Title and description SHALL be sent as metadata, from the record in the page's language. The root page SHALL carry the locale of the site's default language, and the start page of another language the locale of that language; other pages SHALL carry none and inherit it on the target.

#### Scenario: Root page
- **WHEN** the site's root page "Home" is mapped
- **THEN** the document has the root page's id, the name "Home", an empty slug, the root flag, the locale of the default language (for example `de-DE`), and no parent

#### Scenario: Other page
- **WHEN** the page "Team" with the description "Our people" is mapped
- **THEN** its metadata has the title "Team" and the description "Our people", and it has no locale

#### Scenario: Start page of a language
- **WHEN** the English translation of the root page is mapped
- **THEN** the document has the locale `en-US` and no root flag

#### Scenario: Translated page
- **WHEN** the English translation "Team" with the description "Our people in Berlin" is mapped
- **THEN** its metadata has the English title and description, and it has no locale

### Requirement: Structure only until content is mapped
The built-in mapping SHALL send no content and no page type for pages of a site without a mapping file: the target uses its default page type and the page has no slots or data. For pages of a site with a mapping file, the document SHALL additionally carry the type, data and slots defined by the content mapping. A mapping supplied by the installation SHALL be able to replace the built-in one without changes to publishing or status.

#### Scenario: Built-in mapping
- **WHEN** a page with content elements of a site without a mapping file is mapped
- **THEN** the document contains no type, no data and no slots

#### Scenario: Site with a mapping file
- **WHEN** a page of a site with a mapping file is mapped
- **THEN** the document contains the page structure as before, and the type, data and slots from the content mapping

#### Scenario: Replaced mapping
- **GIVEN** the installation provides its own page mapping
- **WHEN** a page is published from the page tree
- **THEN** the document of that mapping is sent, and the status is derived from it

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

### Requirement: Pages outside their time window
A page SHALL be publishable only within its start and end time. Before its start time or after its end time the mapping SHALL report that the page is not publishable, naming the start or end time, and nothing SHALL be sent.

#### Scenario: Page before its start time
- **WHEN** a page that starts on 1 March, 08:00 is mapped before that time
- **THEN** the mapping reports that the page starts on 1 March, 08:00, and no document is produced

#### Scenario: Page after its end time
- **WHEN** a page that ended on 3 November is mapped after that time
- **THEN** the mapping reports that the page ended on 3 November, and no document is produced

#### Scenario: Page within its time window
- **WHEN** a page that started on 1 March and ends on 31 May is mapped on 15 April
- **THEN** a page document is produced
