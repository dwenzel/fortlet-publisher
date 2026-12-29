# shortcut-pages Specification

## Purpose

How TYPO3 shortcut pages are published: as redirect pages whose target follows the shortcut mode (a page by its Fortlet id, the parent, or the first child on the target), so that the shortcut and the pages below it reach the target at their CMS addresses.

## Requirements

### Requirement: Shortcuts as redirect pages
A publishable shortcut page SHALL be sent to a target as a redirect page of the Fortlet contract (server change `redirect-pages`): with its id, parent, slug, name, metadata and navigation as for other pages, without `type`, `data` or `slots`, and with `redirect`. The publisher SHALL send no `status`, so the target answers with 307, as TYPO3 answers a shortcut. The content of the shortcut page SHALL NOT be mapped or sent.

#### Scenario: Shortcut to a selected page
- **GIVEN** the shortcut "Press" (`/press`) with the selected page "Press area"
- **WHEN** "Press" is published
- **THEN** the target receives a page with slug `press` and `redirect: { page: <Fortlet id of "Press area"> }`, and no type, data or slots

#### Scenario: Content on a shortcut page
- **GIVEN** the shortcut "Careers" has content elements
- **WHEN** "Careers" is published
- **THEN** the elements are not sent, and no item usage is recorded for the page

#### Scenario: Target without redirect pages
- **GIVEN** a target whose server does not know redirect pages
- **WHEN** a shortcut is published to it
- **THEN** the target refuses the document, and the publication is recorded as failed with the target's reason

### Requirement: Redirect by shortcut mode
The redirect SHALL follow the shortcut mode: "selected page" names the selected page's Fortlet id in `redirect.page`, as it is even when it is a shortcut, or acts as "first subpage" without a selected page; "first subpage" and "random subpage" set `redirect.firstChild` to `true`; "parent page" names the Fortlet id of the shortcut's parent on the target.

#### Scenario: First subpage
- **GIVEN** the shortcut "Careers" in the mode "first subpage"
- **WHEN** "Careers" is published
- **THEN** its redirect is `{ firstChild: true }`, and the target leads to the first child of "Careers" it holds, also after subpages are added, moved or removed, without publishing "Careers" again

#### Scenario: Random subpage
- **GIVEN** the shortcut "Highlights" in the mode "random subpage"
- **WHEN** "Highlights" is published
- **THEN** its redirect is `{ firstChild: true }`

#### Scenario: Parent page
- **GIVEN** the shortcut "Back" in the mode "parent page", below the page "Services"
- **WHEN** "Back" is published
- **THEN** its redirect names the Fortlet id of "Services"

#### Scenario: Selected page is a shortcut
- **GIVEN** the shortcut "Media" with the selected page "Press", itself a shortcut
- **WHEN** "Media" is published
- **THEN** its redirect names the Fortlet id of "Press"

### Requirement: Shortcuts that are not publishable
A shortcut in the mode "selected page" SHALL NOT be publishable when its selected page does not exist, is deleted, or belongs to another site. The mapping SHALL report this with a reason an editor can understand, and nothing SHALL be sent. Otherwise a shortcut SHALL be publishable under the same conditions as other pages: not hidden, within its start and end time, and below pages that do not block it.

#### Scenario: Selected page deleted
- **GIVEN** the shortcut "Press" whose selected page was deleted
- **WHEN** "Press" is mapped
- **THEN** the mapping reports that the page the shortcut leads to does not exist, and nothing is sent

#### Scenario: Shortcut to another site
- **GIVEN** the shortcut "Partner" whose selected page belongs to another site
- **WHEN** "Partner" is mapped
- **THEN** the mapping reports that the shortcut leads to a page of another site, and nothing is sent

#### Scenario: Hidden shortcut
- **GIVEN** the hidden shortcut "Careers"
- **WHEN** "Careers" is mapped
- **THEN** the mapping reports that hidden pages are not published

### Requirement: Translated shortcuts
A translation of a shortcut SHALL be sent as a redirect page in its language, with the mode of the default shortcut. A redirect that names a page SHALL name that page's translation in the language; if it has no publishable translation, the translated shortcut SHALL NOT be publishable, with the reason. A redirect to the first child SHALL stay `{ firstChild: true }`, so the target leads to the first child of the translation.

#### Scenario: English shortcut to a selected page
- **GIVEN** the shortcut "Press" with the selected page "Press area", both with English translations
- **WHEN** the English "Press" is published
- **THEN** its redirect names the Fortlet id of the English "Press area"

#### Scenario: Selected page without translation
- **GIVEN** the shortcut "Press" has an English translation, and "Press area" has none
- **WHEN** the English "Press" is mapped
- **THEN** the mapping reports that the page the shortcut leads to has no translation in English, and nothing is sent
