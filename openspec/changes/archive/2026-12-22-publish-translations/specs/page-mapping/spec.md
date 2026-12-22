## MODIFIED Requirements

### Requirement: Publishable pages
Only the live version of a page SHALL be published, in the default language or, as `translations` defines, a language of the target. A page SHALL be publishable only if it is not a link, shortcut, mount point, backend section, spacer, folder or recycler page, is not hidden and not deleted, and belongs to a site with an id namespace. For any other page the mapping SHALL report that the page is not publishable, with a reason an editor can understand, and nothing SHALL be sent.

#### Scenario: Standard page
- **WHEN** a visible standard page of a site with an id namespace is mapped
- **THEN** a page document is produced

#### Scenario: Page type added by the installation
- **WHEN** a visible page of a page type the installation defines is mapped
- **THEN** a page document is produced

#### Scenario: Shortcut
- **WHEN** a shortcut page is mapped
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
