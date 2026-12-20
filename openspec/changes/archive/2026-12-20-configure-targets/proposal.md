# Proposal

## Why

Publishing from TYPO3 to Fortlet needs three things before any content can be sent: knowing where to send it (one or more targets per site, for example preview and production), a way to send a page or an item to a target, and a record of what was sent where, so that editors can later see the publishing status per target. These are the foundation for the mapping and the backend UI that follow in later changes.

## What Changes

- Targets are configured per site in the TYPO3 site configuration: an identifier, a label, the base URL of the Fortlet server and its API key. The API key is read from an environment variable through `%env()%`, so it does not have to be stored in files or the database.
- Each site that has targets also declares a UUID namespace, `fortletIdNamespace`, next to its targets. The Fortlet id of a record is derived from it as a UUID version 5 of the table and the live uid, so ids are stable without being stored in the records, equal on every target of the site, and different between installations with different namespaces.
- Each target identifier becomes a permission that can be granted to backend user groups. Only admins and members of a group with that permission may publish to the target.
- A client sends one page (with its embedded items) or one independent item per request to a target, and removes them again, using the existing backend endpoints of the Fortlet API (version 1.0.0, `spec/feServerAPI.yaml` in the Fortlet server repository). It turns the answers into results the rest of the extension can act on: success, validation errors with their locations, authentication errors, conflicts and transport errors. The client is used through an interface, so that a batch endpoint planned on the server side can replace it later without changing its callers.
- Every successful publication is recorded locally, per record and target: when it was published and a checksum of the data that was sent. Failed attempts are recorded with their error. From this record a publishing status per target is derived: not published, published, or changed since publication.
- CI gets PHP lint, PHPStan, unit tests and functional tests for TYPO3 13 and 14.

Out of scope: the mapping from TYPO3 records to Fortlet pages and items, and every backend UI (page tree, context menu, edit form, module). They follow in later changes and build on this one.

## Capabilities

### New Capabilities
- `publishing-targets`: configuration of Fortlet targets per site and the permission to publish to each target.
- `target-client`: sending pages and independent items to a target and removing them, and reporting the outcome.
- `fortlet-ids`: deterministic Fortlet ids of TYPO3 records, derived from the site's namespace, and the lookup of published ids.
- `publication-status`: the local record of publications per record and target, and the status derived from it.

### Modified Capabilities
- None.

## Impact

- New PHP code under `Classes/` (configuration, client, publication record), service configuration, one database table (`ext_tables.sql`), registration of custom permission options.
- Uses the PSR-18 HTTP client and PSR-17 factories that TYPO3 provides; no new runtime dependencies.
- New dev dependencies for tests and static analysis (PHPUnit, typo3/testing-framework, PHPStan).
- Installing projects add a `fortletTargets` section to their site configuration and provide the API keys as environment variables.
- Relies on the Fortlet API as of version 1.0.0. If the server changes its write endpoints (planned in its change `publish-to-targets`), the client implementation changes; callers do not.
