# Tasks

## 1. Failed checks

- [x] 1.1 `Publisher`: record a failed page publication without a request, with the time of the publisher's clock
- [x] 1.2 `PageActionController::publish()`: record the failure when the types cannot be read or a type is missing, with the message the editor gets
- [x] 1.3 `PageActionController::publishWithTranslations()`: the same for every page of the request
- [x] 1.4 Functional tests for the scenarios "Target not reachable for the check of types" and "Type missing on the target" and "Page with translations"

## 2. Toolbar

- [x] 2.1 `JobList`: count as sent only entries in the state sent
- [x] 2.2 Functional test for "Finished job with a failure"

## 3. Documentation and checks

- [x] 3.1 `Documentation/Editors/State.rst` and `Documentation/Editors/Subpages.rst`
- [x] 3.2 `CHANGELOG.md` under Unreleased
- [x] 3.3 `composer test:unit`, `composer test:functional`, `composer phpstan`, and `openspec validate --all --strict` pass
