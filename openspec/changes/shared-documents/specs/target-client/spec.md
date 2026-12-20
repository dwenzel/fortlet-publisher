## ADDED Requirements

### Requirement: Publish a shared document
The client SHALL publish a shared document by name, with or without a locale, to a target, sending the document as a JSON object, and SHALL report the outcome by kind as for pages.

#### Scenario: Labels for a locale
- **WHEN** the document "lang" is published to a target with the locale `de-DE`
- **THEN** the target receives it under the name "lang" for `de-DE`, and a success is reported

#### Scenario: Refused name
- **WHEN** the target refuses the name
- **THEN** a refusal is reported with the target's message
