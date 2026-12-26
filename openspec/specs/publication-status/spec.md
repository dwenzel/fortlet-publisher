# publication-status Specification

## Purpose

Keeps a local record of what was published to which target and when, so that the publishing status of a record can be shown per target without asking the targets.

## Requirements

### Requirement: Successful publications are recorded
After a successful publication of a page or an independent item to a target, the extension SHALL record, for the source record, the target identifier, the Fortlet id, the kind (page or item), the time of publication and a checksum of the data that was sent. A later successful publication of the same record to the same target SHALL replace the entry.

#### Scenario: First publication
- **WHEN** a page is published successfully to `preview`
- **THEN** a record exists for that page and `preview` with the publication time and the checksum of the sent data

#### Scenario: Republication
- **GIVEN** a page was published to `preview` with the checksum `A`
- **WHEN** it is published again with the checksum `B`
- **THEN** exactly one record exists for that page and `preview`, with the checksum `B` and the new time

#### Scenario: Targets are independent
- **WHEN** a page is published to `preview` only
- **THEN** there is no record for that page and `production`

### Requirement: Checksum depends only on the data
The checksum SHALL be computed from the data sent to the target so that equal data gives an equal checksum regardless of the order of object keys, and any change of a value, of the order of list entries or of the set of keys gives a different checksum.

#### Scenario: Key order does not matter
- **WHEN** the checksums of `{"a": 1, "b": 2}` and `{"b": 2, "a": 1}` are computed
- **THEN** they are equal

#### Scenario: List order matters
- **WHEN** the checksums of two pages that differ only in the order of the items in a slot are computed
- **THEN** they differ

### Requirement: Failed attempts are recorded
A publication or removal that does not succeed SHALL be recorded for the source record and target with its time and the outcome's kind and message. It SHALL NOT change the time and checksum of the last successful publication. A later success SHALL clear the recorded failure.

#### Scenario: Failure after success
- **GIVEN** a page was published to `preview` successfully
- **WHEN** a later publication to `preview` is rejected with violations
- **THEN** the record keeps the earlier time and checksum and shows the failure with its message

#### Scenario: Success clears the failure
- **GIVEN** the last attempt to publish a page to `preview` failed
- **WHEN** the page is published successfully
- **THEN** the record shows no failure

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

### Requirement: Status per record and target
For a source record and a target, the extension SHALL report one status: not published, when there is no successful publication; published, when the checksum of the record's current data equals the recorded checksum; changed, when it differs. If the current data cannot be determined, the status SHALL be published with the time of publication. A recorded failure SHALL be reported alongside the status.

#### Scenario: Never published
- **WHEN** the status of a page that was never published to `preview` is requested
- **THEN** the status is not published

#### Scenario: Unchanged since publication
- **GIVEN** a page was published to `preview` with the checksum `A`
- **WHEN** its status is requested and its current data has the checksum `A`
- **THEN** the status is published, with the time of publication

#### Scenario: Changed since publication
- **GIVEN** a page was published to `preview` with the checksum `A`
- **WHEN** its status is requested and its current data has the checksum `B`
- **THEN** the status is changed

#### Scenario: Status with a failed attempt
- **GIVEN** a page was published to `preview` and a later attempt failed
- **WHEN** its status is requested
- **THEN** the status is reported together with the failure and its message

### Requirement: Removal clears the record
After a successful removal of a page or item from a target, the extension SHALL delete the record of the source record for that target, so that its status is not published again.

#### Scenario: Removed page
- **GIVEN** a page was published to `preview`
- **WHEN** it is removed from `preview` successfully
- **THEN** its status for `preview` is not published

### Requirement: Records follow deleted source records
When a source record is deleted in TYPO3, its publication records SHALL be kept until the record has been removed from each target, so that the extension can still tell which targets need a removal.

#### Scenario: Deleted page still published
- **GIVEN** a page was published to `preview` and is then deleted in TYPO3
- **WHEN** the publication records for `preview` are listed
- **THEN** the record of the deleted page is still listed

### Requirement: Waiting for the start time
The extension SHALL record per page and target that a page waits for its start time, with that time. A successful publication or removal of the page on that target, or a run that finds the page not publishable, SHALL end the wait. The status of a waiting page SHALL report the wait and its time alongside its state.

#### Scenario: Waiting, never published
- **GIVEN** "Campaign" waits on `preview` for 1 March, 08:00
- **WHEN** its status for `preview` is requested
- **THEN** the status is not published, with the wait for 1 March, 08:00

#### Scenario: Published at the start time
- **GIVEN** "Campaign" waits on `preview`
- **WHEN** it is published to `preview` successfully
- **THEN** its status is published and it no longer waits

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
