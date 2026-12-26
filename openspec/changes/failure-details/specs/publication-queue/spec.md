## ADDED Requirements

### Requirement: Reasons of failed entries
The reason of a failed entry of a job SHALL name the kind and message of the failure and, when the target rejected it, the first three violations with their locations and the number of further ones. The toolbar SHALL show this reason with the page.

#### Scenario: Entry rejected for its parent
- **WHEN** an entry of a job is rejected with the violation `/parent: parent page is not stored`
- **THEN** the toolbar lists the page with a reason that contains `/parent: parent page is not stored`
