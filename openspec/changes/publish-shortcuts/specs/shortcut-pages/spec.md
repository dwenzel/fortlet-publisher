## ADDED Requirements

### Requirement: Shortcuts as redirect pages
A shortcut page that is publishable SHALL be sent to a target as a redirect page: with its id, parent, slug, name, metadata and navigation as for other pages, without a type, data, slots or files, and with the Fortlet id of the page it leads to as the target of a temporary redirect, in the form the Fortlet contract defines for redirect pages (server change `redirect-pages`). The content of the shortcut page itself SHALL NOT be mapped or sent. No TYPO3 identifier SHALL appear in the document.

#### Scenario: Section that leads to its first subpage
- **GIVEN** the shortcut "Careers" (`/careers`) that leads to its first subpage "Jobs" (`/careers/jobs`)
- **WHEN** "Careers" is published
- **THEN** the target receives a redirect page with slug `careers` whose redirect names the Fortlet id of "Jobs", and no type, data or slots

#### Scenario: Content on a shortcut page
- **GIVEN** the shortcut "Careers" has content elements
- **WHEN** "Careers" is published
- **THEN** the elements are not sent, and no item usage is recorded for the page

#### Scenario: Target without redirect pages
- **GIVEN** a target whose server does not know redirect pages
- **WHEN** a shortcut is published to it
- **THEN** the target refuses the document, and the publication is recorded as failed with the target's reason

### Requirement: The page a shortcut leads to
The page a shortcut leads to SHALL be determined by its shortcut mode as in TYPO3: the selected page, or the first subpage when none is selected; the first subpage; or the parent page. The mode "random subpage" SHALL lead to the first subpage. A shortcut that leads to another shortcut SHALL be followed, up to the limit the menu lists use. The redirect SHALL name the page found, whether or not it is on the target.

#### Scenario: Selected page
- **GIVEN** the shortcut "Press" with the selected page "Press area"
- **WHEN** "Press" is published
- **THEN** its redirect names the Fortlet id of "Press area"

#### Scenario: Chain of shortcuts
- **GIVEN** the shortcut "Media" leads to the shortcut "Press", which leads to "Press area"
- **WHEN** "Media" is published
- **THEN** its redirect names the Fortlet id of "Press area"

#### Scenario: Random subpage
- **GIVEN** the shortcut "Highlights" in the mode "random subpage", with the subpages "A" and "B" in this order
- **WHEN** "Highlights" is published
- **THEN** its redirect names the Fortlet id of "A"

#### Scenario: Hidden first subpage
- **GIVEN** the shortcut "Careers" in the mode "first subpage", whose first subpage "Draft" is hidden and second is "Jobs"
- **WHEN** "Careers" is published
- **THEN** its redirect names the Fortlet id of "Jobs"

#### Scenario: Page it leads to is not on the target
- **GIVEN** the shortcut "Careers" leads to "Jobs", which is not published to the target
- **WHEN** "Careers" is published
- **THEN** the redirect page is sent, and the target answers its address as its contract says for a redirect to a page it does not hold

### Requirement: Shortcuts that are not publishable
A shortcut SHALL NOT be publishable when the page it leads to cannot be determined (no selected page and no visible subpage, a loop, or more steps than the limit), or when that page belongs to another site. The mapping SHALL report this with a reason an editor can understand, and nothing SHALL be sent. Otherwise a shortcut SHALL be publishable under the same conditions as other pages: not hidden, within its start and end time, and below pages that do not block it.

#### Scenario: Shortcut without a target
- **GIVEN** the shortcut "Archive" in the mode "first subpage" without visible subpages
- **WHEN** "Archive" is mapped
- **THEN** the mapping reports that the page the shortcut leads to cannot be determined, and nothing is sent

#### Scenario: Shortcut to another site
- **GIVEN** the shortcut "Partner" whose selected page belongs to another site
- **WHEN** "Partner" is mapped
- **THEN** the mapping reports that the shortcut leads to a page of another site, and nothing is sent

#### Scenario: Hidden shortcut
- **GIVEN** the hidden shortcut "Careers"
- **WHEN** "Careers" is mapped
- **THEN** the mapping reports that hidden pages are not published

### Requirement: Translated shortcuts
A translation of a shortcut SHALL be sent as a redirect page in its language. Its redirect SHALL name the translation, in the same language, of the page the default shortcut leads to, as determined for the default language. If that page has no publishable translation in the language, the translation of the shortcut SHALL NOT be publishable, with the reason.

#### Scenario: English shortcut
- **GIVEN** the shortcut "Careers" leads to "Jobs", and both have English translations
- **WHEN** the English "Careers" is published
- **THEN** its redirect names the Fortlet id of the English "Jobs"

#### Scenario: Page it leads to without translation
- **GIVEN** the shortcut "Careers" has an English translation, and "Jobs" has none
- **WHEN** the English "Careers" is mapped
- **THEN** the mapping reports that the page the shortcut leads to has no translation in English, and nothing is sent

### Requirement: Redirects that change
When the page a published shortcut leads to changes (another page selected, the mode changed, or the first subpage changes because pages are added, moved, hidden or deleted), the shortcut SHALL be shown as edited and SHALL be queued for publishing again to each target it is published to.

#### Scenario: New first subpage
- **GIVEN** the published shortcut "Careers" leads to its first subpage "Jobs"
- **WHEN** the editor moves "Working here" before "Jobs"
- **THEN** "Careers" is shown as edited and queued, and the next run sends it with a redirect to "Working here"
