# Tasks

## 1. Configuration and sources

- [ ] 1.1 Parse `shared` in `MappingParser` (names, `as`, options validated by the source) and keep it in `MappingConfiguration`; verify with unit tests for a valid section, an invalid name, an unknown source and invalid options
- [ ] 1.2 Add the `SharedSource` interface and registry (autoconfigured, like converters); verify with a unit test of the registry
- [ ] 1.3 Add the `labels` source: read a translation file for a site language with fallback to the source text, nest by dotted ids, report conflicting ids; verify with functional tests for nesting, a missing translation and a conflict

## 2. Publishing

- [ ] 2.1 Add `publishShared()` to `TargetClient`, `HttpTargetClient` and `FakeTargetClient`; verify with unit tests of the request (path, locale, body) and the outcomes
- [ ] 2.2 Add `SharedPublisher` that publishes each document for each site language and collects the results; verify with functional tests for two languages, a refused name and a site without shared documents
- [ ] 2.3 Add the command `fortlet:shared:publish <site> [<target>]` with exit codes; verify with functional tests
- [ ] 2.4 Offer the action on the site's root page in the publish buttons and the context menu per permitted target, and handle it on the server with the permission check and a message; verify with functional tests of the controller and the offered entries

## 3. Checks, documentation and integration

- [ ] 3.1 Check the `shared` section in `fortlet:mapping:check`; describe shared documents, sources and the deployment step in the README
- [ ] 3.2 In the local TYPO3 13.4 installation against the Fortlet test server with a template set that declares `lang`: publish labels from a site package's translation file and check a rendered label
- [ ] 3.3 Run `openspec validate shared-documents --strict`, PHPStan, unit and functional tests, and confirm all CI jobs pass
