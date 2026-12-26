## Context

`HttpTargetClient` turns a 400 answer into `Outcome::rejected($status, $message, $violations)`; `Violation` has `location` and `message`. `PublicationRepository::recordFailure()` writes `failure_kind` and `failure_message`. `AnswersActions` passes violations to the notification of a single publication. `QueueSender::settle()` stores `kind: message` as the reason of a failed entry, which `JobList` shows in the toolbar. `StateLabels::state()` writes "last attempt failed (%s)" with the kind only; the page tree, `PublishButtons` and `RecordPublishButtons` use it.

`SubtreeSelector::select()` gives the pages of a job with their level below the job's page; `PageChain::parent()` gives the page a page hangs below on the target (folders and spacers skipped). A publication record with `published_at > 0` and no later removal means the page is on the target as far as the publisher knows.

## Goals / Non-Goals

**Goals:**
- Every recorded failure says why, wherever the failure is shown.
- An editor learns before queuing a job that it would fail for missing pages above, and can fix it in the same step.

**Non-Goals:**
- Asking the target whether the pages above exist. The publisher's own records decide; a target that lost its data is a different problem.
- Publishing pages above automatically, without the editor choosing it.
- A check before a single publication. Its notification already shows the target's violations, and the recorded failure now keeps them.

## Decisions

- **One JSON field `failure_violations`** in `tx_fortletpublisher_publication`: a list of `{location, message}`, at most 20, each message cut to 500 characters. Cleared with the other failure fields on success. Alternative: a table of violations; nothing queries single violations, so a field is enough.
- **Reason of a job entry:** `kind: message`, then up to 3 violations as `location: message`, separated by `; `, and "and N more". The entry's reason stays text, as the toolbar shows it as it is.
- **Shown text:** the state text "last attempt failed (rejected)" is followed by the message and up to 3 violations in the same form. The page tree shows it as the tooltip it already has; the buttons show it in the entry of the target.
- **Pages above in the dialog:** for the job's page, the pages above it up to the root page whose `PageChain::parent()` chain has no successful publication on the target are collected, nearest first, stopping at the first page that is on the target. The root page counts like any other page. The dialog lists their titles and offers a checkbox "Also publish the N pages above" (off by default). When checked, they are enqueued in the same job before the page, with negative levels (-1 for the nearest), so they are sent first; their state in the job counts like other entries. Alternative: a separate job; the order between two jobs is not guaranteed.
- **Pages above that are not publishable** (hidden, not a published type) are named with their reason; the checkbox is then not offered, since including them cannot help.

## Risks / Trade-offs

- [Records say a page above is on the target while the target lost it] → the job is rejected as today, and the failure now shows the violation.
- [Negative levels in `tx_fortletpublisher_job_entry.level`] → the field becomes signed; the depth filter of `Subtree::pages()` only reads levels below the page.
- [Long violation lists] → limited to 20 stored and 3 shown.

## Migration Plan

Database schema update adds the field and makes `level` signed. Existing failures have no violations and are shown as before.

## Open Questions

None.
