## MODIFIED Requirements

### Requirement: Publishing per language or globally
A shared document per language SHALL be published to a target for each language that the target publishes, with the locale of that language in the format used for pages. A global document SHALL be published once without locale, computed for the site's default language. Each document and locale SHALL be published on its own, and the result SHALL be reported for each, with the target's message when it refuses one.

#### Scenario: Two languages
- **GIVEN** a site with the languages German (`de-DE`) and English (`en-US`), a target that publishes both, and the shared document "lang"
- **WHEN** the shared documents are published to the target
- **THEN** "lang" is published once with the locale `de-DE` and once with `en-US`, each from that language's labels

#### Scenario: Language the target does not publish
- **GIVEN** the same site and a target that publishes German only
- **WHEN** the shared documents are published to that target
- **THEN** "lang" is published with the locale `de-DE` only

#### Scenario: Global document
- **GIVEN** the shared document "settings" with `perLanguage: false` on a site with two languages
- **WHEN** the shared documents are published to a target
- **THEN** "settings" is published once, without locale

#### Scenario: Name the template set does not declare
- **WHEN** the target refuses "lang" because its template set does not declare it
- **THEN** the result for "lang" names the refusal and the target's message, and other documents are still published
