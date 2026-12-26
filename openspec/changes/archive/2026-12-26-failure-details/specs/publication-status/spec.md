## ADDED Requirements

### Requirement: Violations of a failed attempt
A failed attempt that the target rejected SHALL be recorded with the target's violations, each with its location and message, up to 20. A later success SHALL clear them with the failure. The status of a record SHALL report the failure with its message and violations, and the page tree and the publish buttons SHALL show the message and the first three violations, with the number of further ones.

#### Scenario: Page rejected in a job
- **GIVEN** the target rejects the page "Archive" with the violation `/parent: parent page is not stored`
- **WHEN** a job sends "Archive"
- **THEN** the page tree shows for "Archive" that the last attempt failed, with the message and the violation `/parent: parent page is not stored`

#### Scenario: Success clears the violations
- **GIVEN** the last attempt to publish "Archive" was rejected with violations
- **WHEN** "Archive" is published successfully
- **THEN** its status shows no failure and no violations

#### Scenario: Many violations
- **GIVEN** the target rejects a page with 5 violations
- **WHEN** the editor looks at the page in the page tree
- **THEN** it shows the first 3 violations and that there are 2 more
