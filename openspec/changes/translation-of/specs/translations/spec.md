## ADDED Requirements

### Requirement: Original of a translation
A published page translation SHALL carry `translationOf`, the Fortlet id of its default-language page, derived as the id of that page. The start page of a language SHALL name the site's root page. A page in the default language SHALL NOT carry `translationOf`. All translations of a page SHALL name the same page, also when a translation was made from another translation.

#### Scenario: Translation of a page
- **GIVEN** the target publishes English, and the page "Team" has an English translation
- **WHEN** the translation is mapped
- **THEN** its document carries `translationOf` with the id of the page "Team"

#### Scenario: Start page of a language
- **WHEN** the English translation of the site's root page is mapped
- **THEN** its document carries `translationOf` with the id of the root page

#### Scenario: Page in the default language
- **WHEN** the page "Team" is mapped
- **THEN** its document carries no `translationOf`

#### Scenario: Translation of a translation
- **GIVEN** the French translation of "Team" was made from its English translation
- **WHEN** the French translation is mapped
- **THEN** its `translationOf` names the page "Team", not the English translation

#### Scenario: Workspace version of a translation
- **GIVEN** a workspace version of the English translation of "Team"
- **WHEN** it is mapped
- **THEN** its `translationOf` names the live page "Team"
