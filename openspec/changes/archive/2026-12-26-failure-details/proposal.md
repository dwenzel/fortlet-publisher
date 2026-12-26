## Why

When a target rejects a page, it answers with violations: each names a location in the document and what is wrong there, for example `/parent: the parent page … is not stored`. Editors see them only in the notification right after publishing the page themselves. For pages sent by a job or the scheduled run, the publisher keeps only the kind and message of the failure ("rejected: Invalid page"). The page tree, the publish buttons and the toolbar then say that the page failed, but not why. A page can fail like that for days, and finding the reason means reading the target's log.

The most common reason is a parent page that is not on the target: the page was published or queued on its own, while the page above it never was, or was removed there.

## What Changes

- A failed attempt keeps the target's violations with its kind and message, for every way a page or item is sent: a single publication, a job and the scheduled run.
- The page tree, the publish buttons and the toolbar of jobs show the reason of a failure: its message and the first violations, with the number of further ones.
- The dialog for publishing a page with its subpages warns when pages above the page are not on the target, so that the job would be rejected. It names them, and the editor can include them in the job.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `publication-status`: failed attempts keep the violations; the status reports them.
- `publication-queue`: failures of a job show their violations.
- `manual-publishing`: the depth dialog warns about pages above that are not on the target and can include them.

## Impact

- Table `tx_fortletpublisher_publication`: a new field for the violations of the last failure (JSON). `PublicationRepository`, `Publication`.
- `QueueSender` and the scheduled run: the reason of a failed entry includes the violations.
- `StateLabels`, `PageTreeStatus`, `PublishButtons`, `RecordPublishButtons`, `JobList`, the toolbar's JavaScript.
- `QueueController` (dialog), `SubtreeSelector`, `QueueRepository::enqueue` (pages above with their level), the dialog's JavaScript, language files.
- Functional tests for recording and showing violations and for the dialog; documentation for editors and administrators; `CHANGELOG.md`.
- No change to the contract with the target: the violations are already part of its answers.
