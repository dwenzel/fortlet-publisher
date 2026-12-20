# Tasks

## 1. Tooling

- [ ] 1.1 Add dev dependencies (PHPUnit, typo3/testing-framework, PHPStan with the TYPO3 extension) and Composer scripts `test:unit`, `test:functional`, `phpstan`; verify `composer install` and each script run in a container (no tests yet: the runs end without errors)
- [ ] 1.2 Add PHPUnit configurations for unit and functional tests (functional tests on SQLite) and a PHPStan configuration at a strict level; verify `composer phpstan` passes on the empty `Classes/`
- [ ] 1.3 Extend `.github/workflows/ci.yml` with PHP lint (8.3, 8.4, 8.5), PHPStan, unit tests (TYPO3 13.4 and 14 on PHP 8.3, 8.4, 8.5) and functional tests (one PHP version per TYPO3 version); verify all jobs pass on the pull request

## 2. Targets per site

- [ ] 2.1 Add the target value object and the validation of target entries (identifier format and uniqueness, absolute http/https base URL, non-empty API key); verify with unit tests for each rule in spec `publishing-targets`, including that error messages contain no API key
- [ ] 2.2 Add the target registry that reads `fortletTargets` from a site's configuration and returns usable targets in order plus invalid entries with reasons; verify with functional tests using a site configuration with two targets, one without targets, a duplicate identifier and an `%env()%` key with the variable set and unset
- [ ] 2.3 Document the `fortletTargets` configuration and the environment variables in `README.md` (or `Documentation/`); verify the documented example is the one used in the functional test fixture

## 3. Permissions

- [ ] 3.1 Add the permission service (admins always allowed, others need `tx_fortletpublisher:<identifier>` in `custom_options`); verify with unit tests for admin, editor with and without the permission
- [ ] 3.2 Register one custom permission option per target identifier of all sites in a `BootCompletedEvent` listener, labelled with the target label; verify with a functional test that `$GLOBALS['TYPO3_CONF_VARS']['BE']['customPermOptions']['tx_fortletpublisher']` lists exactly the configured identifiers and that a group with the option passes the check

## 4. Target client

- [ ] 4.1 Add the `Outcome` value object (success, rejected with violations, not authorised, conflict, failed; HTTP status and message) and the `TargetClient` interface; verify with unit tests for construction and accessors
- [ ] 4.2 Implement the HTTP client for pages (PUT, POST on 404), items (POST) and removal (DELETE, 404 counts as success), with the `X-Api-Key` header, JSON bodies, a 10 second timeout and TYPO3's HTTP settings; verify with unit tests against a mocked HTTP client for every scenario in spec `target-client`, using answers shaped as in the Fortlet API 1.0.0
- [ ] 4.3 Make sure no API key reaches logs or outcome messages and long response bodies are shortened; verify with unit tests that inspect logged records and messages

## 5. Publication record and status

- [ ] 5.1 Add the canonical JSON encoder and the SHA-256 checksum; verify with unit tests for key order, list order, empty object vs. empty list, nested structures and Unicode
- [ ] 5.2 Add `ext_tables.sql` with `tx_fortletpublisher_publication` and the repository to record successes, failures and removals; verify with functional tests for every scenario in spec `publication-status` that concerns recording, including that rows of deleted source records stay
- [ ] 5.3 Add the status service that derives not published / published / changed and reports a recorded failure; verify with unit tests for each status scenario in spec `publication-status`

## 6. Integration

- [ ] 6.1 Install the branch in a local TYPO3 13.4 installation, configure a target pointing to a locally running Fortlet server, and publish one hand-written page and one item through the client with the publication record updated; verify by reading them back from the server's public API and by the status reported for both
- [ ] 6.2 Run `openspec validate configure-targets --strict` and the full CI workflow; verify both pass

## Workflow follow-up

- Archive the change after the pull request has been reviewed and merged.
