# target-client Specification

## Purpose

Sends pages and independent items to a Fortlet target and removes them again, using the backend write endpoints of the Fortlet API (version 1.0.0 in the Fortlet server repository), and reports each outcome in a form the extension can act on.

## Requirements

### Requirement: Publish a page
The extension SHALL publish a page, given as a complete Fortlet page with its embedded items, by writing it to the target's backend page endpoint for its id, authenticated with the target's API key in the `X-Api-Key` header. If the target does not know the page yet, the extension SHALL create it. The data SHALL be sent unchanged as JSON.

#### Scenario: Page already on the target
- **GIVEN** the target already stores the page with id `P`
- **WHEN** the page `P` is published
- **THEN** the target stores the sent page and the outcome is success

#### Scenario: New page
- **GIVEN** the target does not store a page with id `P`
- **WHEN** the page `P` is published
- **THEN** the page is created on the target and the outcome is success

### Requirement: Publish an independent item
The extension SHALL publish an independent item by writing it to the target's backend item endpoint, authenticated as for pages. An item that the target does not know yet SHALL be created, an existing one replaced.

#### Scenario: New or existing item
- **WHEN** the item with id `I` is published, whether or not the target stores it already
- **THEN** the target stores the sent item and the outcome is success

#### Scenario: Item embedded elsewhere
- **GIVEN** the target stores `I` as an item embedded in a page
- **WHEN** `I` is published as an independent item
- **THEN** the outcome is a conflict, reported with the target's message

### Requirement: Remove a page or an item
The extension SHALL remove a page or an independent item from a target by its id. Removing something the target does not store SHALL count as success, so that removal can be repeated safely.

#### Scenario: Remove a stored page
- **WHEN** the stored page `P` is removed
- **THEN** the target no longer stores `P` and the outcome is success

#### Scenario: Remove an unknown item
- **WHEN** an item that the target does not store is removed
- **THEN** the outcome is success

#### Scenario: Page with child pages
- **GIVEN** the page `P` has child pages on the target
- **WHEN** `P` is removed
- **THEN** the outcome is rejected, with the target's message, and `P` stays stored

### Requirement: Outcomes are reported by kind
Every request SHALL end in exactly one outcome: success; rejected because of invalid data, with each violation's location (a JSON Pointer) and message; not authorised; conflict; or failed, for transport errors, timeouts, server errors and unexpected answers. An outcome other than success SHALL carry the HTTP status, if there was one, and a message.

#### Scenario: Validation errors
- **WHEN** the target answers a publication with 400 and the violations `/data/title` "is required" and `/slots/main/0/type` "is not defined"
- **THEN** the outcome is rejected and lists both violations with their locations and messages

#### Scenario: Wrong API key
- **WHEN** the target answers with 401
- **THEN** the outcome is not authorised

#### Scenario: Target unreachable
- **WHEN** the target cannot be reached or does not answer within the configured timeout
- **THEN** the outcome is failed, without an HTTP status, and with a message naming the target

#### Scenario: Server error
- **WHEN** the target answers with 500
- **THEN** the outcome is failed and carries the status 500

### Requirement: Requests are bounded in time
Each request to a target SHALL time out after a fixed limit, 10 seconds by default, so that a slow or unreachable target cannot block the backend indefinitely.

#### Scenario: Slow target
- **WHEN** a target does not answer within the time limit
- **THEN** the request is aborted and the outcome is failed

### Requirement: Publish a shared document
The client SHALL publish a shared document by name, with or without a locale, to a target, sending the document as a JSON object, and SHALL report the outcome by kind as for pages.

#### Scenario: Labels for a locale
- **WHEN** the document "lang" is published to a target with the locale `de-DE`
- **THEN** the target receives it under the name "lang" for `de-DE`, and a success is reported

#### Scenario: Refused name
- **WHEN** the target refuses the name
- **THEN** a refusal is reported with the target's message

### Requirement: Batches of publications and removals
The extension SHALL send several publications and removals of pages and independent items to a target in one batch request, as the Fortlet API contract 1.0.0 defines it. The outcome of each entry SHALL be reported by kind as for the single request: success, rejected with the target's messages, or another failure. If the whole request fails (target not reachable, API key refused, body too large), every entry SHALL be reported with that outcome.

#### Scenario: Mixed results
- **WHEN** a batch publishes the page `P` and removes the page `Q`, and the target rejects `P`
- **THEN** the outcome of `P` is rejected with the target's messages and the outcome of `Q` is success

#### Scenario: Target not reachable
- **WHEN** a batch is sent to a target that cannot be reached
- **THEN** every entry has the outcome not reachable

#### Scenario: Removing an unknown page
- **WHEN** a batch removes a page the target does not store
- **THEN** the outcome of that entry is success
