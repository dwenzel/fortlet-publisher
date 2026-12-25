## ADDED Requirements

### Requirement: Failed checks before sending are recorded
A publication that stops before anything is sent, because the target's types cannot be read or the target does not define a type the data needs, SHALL be recorded as a failed attempt for every page the publication would have sent, with the message the editor gets. As for other failed attempts, the time and checksum of the last successful publication SHALL stay unchanged.

#### Scenario: Target not reachable for the check of types
- **GIVEN** a page was published to `preview` successfully
- **WHEN** an editor publishes it again while `preview` does not answer
- **THEN** nothing is sent, and the record keeps the earlier time and checksum and shows the failure with the message the editor got

#### Scenario: Type missing on the target
- **WHEN** an editor publishes a page whose type `preview` does not define
- **THEN** nothing is sent, and the page is recorded as failed on `preview` with a message naming the missing type

#### Scenario: Page with translations
- **WHEN** an editor publishes a page with its translations and `preview` does not define a type one of them needs
- **THEN** nothing is sent, and the page and each of its translations in the request are recorded as failed on `preview`
