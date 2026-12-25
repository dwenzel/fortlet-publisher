## Why

Publishing a page from the backend checks the target's types before anything is sent. When the types cannot be read (the target does not answer) or the target does not define a type, slot or item type the page needs, the editor gets a message, but the attempt is not recorded: the page keeps its state, for example "published", and nothing shows that the last attempt failed. The requirement "Failed attempts are recorded" asks for a record of every publication that does not succeed.

The toolbar of publishing jobs has a similar gap: it counts failed entries as sent ("3 of 3 sent, 1 failed").

## What Changes

- A publication from the backend that stops at the check of the target's types is recorded as a failed attempt for every page it would have sent (the page, and with "with translations" its translations), with the message the editor gets. The time and checksum of the last success stay as they are.
- The toolbar counts as sent only the entries the target accepted; failed and cancelled entries are counted on their own.
- The manual (state of publishing, toolbar) describes the new behaviour.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `publication-status`: new requirement: a check before sending that fails counts as a failed attempt.
- `publication-queue`: the number of sent entries in the toolbar excludes failed ones.

## Impact

- `PageActionController` (publish, publish with translations), `Publisher` (records a failure without a request), `JobList`.
- Functional tests of the page action and the queue route.
- `Documentation/Editors/State.rst`, `Documentation/Editors/Subpages.rst`, `CHANGELOG.md`.
