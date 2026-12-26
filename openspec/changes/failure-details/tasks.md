## 1. Violations of failed attempts

- [ ] 1.1 Field `failure_violations` (JSON) in `tx_fortletpublisher_publication`; `PublicationRepository::recordFailure()` writes up to 20 violations, success clears them; `Publication` carries them; functional tests
- [ ] 1.2 `StateLabels`: the failed state with message and the first three violations, "and N more"; used by the page tree and both publish button classes; tests
- [ ] 1.3 `QueueSender`: the reason of a failed entry with the first three violations; functional test with a rejecting target

## 2. Pages above in the depth dialog

- [ ] 2.1 Field `level` of `tx_fortletpublisher_job_entry` signed; pages above as negative levels, sent before the page
- [ ] 2.2 A service that lists the pages above a page that are not on a target, up to the first that is, with the reason for pages that cannot be published; functional tests
- [ ] 2.3 `QueueController`: the count answer names them; `enqueue` with `ancestors: true` adds them to the job; functional tests
- [ ] 2.4 Dialog JavaScript and language files (English, German): the note and the checkbox

## 3. Documentation and checks

- [ ] 3.1 Editor documentation (publishing with subpages, failure reasons), administrator notes on the schema update; `CHANGELOG.md`
- [ ] 3.2 Unit and functional tests, PHPStan, `openspec validate --all --strict`
