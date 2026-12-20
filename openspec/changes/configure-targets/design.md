# Design

## Context

The extension contains no code yet: only `composer.json`, an icon and a CI workflow that checks installation on TYPO3 13.4 and 14 with PHP 8.3 to 8.5. See proposal.md for the motivation.

The Fortlet API version 1.0.0 (`spec/feServerAPI.yaml` in the Fortlet server repository) offers these backend writes, all authenticated with `X-Api-Key`:

- `POST /api/v1/backend/pages` creates a page; `PUT /api/v1/backend/pages/{id}` replaces it and answers 404 if it does not exist; `DELETE` answers 400 if the page has child pages and 404 if it is unknown.
- `POST /api/v1/backend/items` creates or replaces an independent item; `PUT /api/v1/backend/items/{id}` and `DELETE` answer 409 for items embedded in a page or item.
- Validation errors are answered with 400 and `{error, violations: [{location, message}]}`.

The server plans a batch endpoint, unpublishing and a status endpoint (its change `publish-to-targets`); their shape is not designed yet.

## Goals / Non-Goals

**Goals:**
- A small, testable core that later changes (mapping, backend UI, batches) build on without changing it.
- No secrets in the database, in files under version control or in logs.
- The status of a record per target can be read from the local database alone, without network requests.

**Non-Goals:**
- Editing targets in the Sites module form. Targets are edited in the YAML file for now; a form can be added later without changing the configuration format.
- Ordering of publications (parents before children, items before the pages that refer to them). That belongs to the publishing change that sends whole subtrees.
- Comparing the local record with the state on the server. That needs the server's status endpoint.

## Decisions

### Targets in the site configuration under `fortletTargets`

```yaml
fortletIdNamespace: 3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10
fortletTargets:
  - identifier: preview
    label: Preview
    baseUrl: 'https://preview.example.org'
    apiKey: '%env(FORTLET_PREVIEW_KEY)%'
```

TYPO3 keeps unknown top-level keys of the site configuration when the Sites module saves the form, resolves `%env()%` placeholders when the configuration is loaded, and exposes everything through `Site::getConfiguration()`. A list (not a map keyed by identifier) keeps the configured order for later display.

A target registry reads the targets of a site through the site finder, validates each entry (spec `publishing-targets`) and returns value objects; invalid entries are returned separately with their reasons so that a UI can show them.

Alternatives: site settings (v13 settings definitions) are editable in the backend but would show and store API keys in `settings.yaml`; extension configuration is global, not per site; database records would put API keys into the database and its dumps. The user chose the site configuration.

### Ids derived, not stored

The Fortlet id of a record is `uuid5(fortletIdNamespace, "<table>:<live uid>")` (spec `fortlet-ids`). Nothing is stored in the records: the same record always gives the same id, on every target of the site. Translations have their own uid in TYPO3 13 and 14 and so their own id; workspace versions use the uid of their live record (`t3ver_oid`).

The namespace is configured per site (user decision). Two installations publishing to the same server, for example a test copy of a database, must use different namespaces, or their ids collide; a copy that should keep addressing the same content keeps the namespace. Changing the namespace of a site makes every id new; the old pages and items stay on the targets until they are removed.

A UUID cannot be turned back into table and uid. The publication record stores the id next to table, uid and target and serves as the lookup for everything that was published.

Alternatives: a UUID field in every published table needs TCA changes in third-party tables and is copied with the record unless excluded, which risks duplicate ids; a separate lookup table (uuid, table, uid) needs upkeep for copies and deletions. Both pay off only if uids are not stable, for example when content is moved between installations by an import that assigns new uids. A lookup table can be added then, filled with the derived ids, without changing published ids.

UUID version 5 is computed with PHP's `sha1` as defined in RFC 9562; no library is needed.

### One permission per target identifier, registered at boot

Permissions use TYPO3's custom permission options, category `tx_fortletpublisher`, one item per target identifier. The check is `$backendUser->check('custom_options', 'tx_fortletpublisher:<identifier>')`, wrapped in a small service that also allows admins.

Custom permission options are read from `$GLOBALS['TYPO3_CONF_VARS']['BE']['customPermOptions']` when the backend user group form is rendered. Target identifiers come from the site configurations, which are not available in `ext_localconf.php`. A listener on the `BootCompletedEvent` collects the identifiers of all sites (the site configuration is cached) and adds the items, labelled with the target's label. Identifiers are restricted to `[a-z0-9_-]`, which excludes the characters that custom permission keys must not contain (`:`, `|`, `,`).

Permissions are per identifier, not per site and identifier: an editor allowed to publish to `preview` may do so on every site that has a `preview` target. This keeps the list of permissions short. Per-site restrictions already follow from the page mounts of the editor.

### Client behind an interface, one request per unit

A `TargetClient` interface offers `publishPage`, `publishItem`, `removePage` and `removeItem`; each takes a target and the data or id and returns an `Outcome` value object (success, rejected with violations, not authorised, conflict, failed). Callers depend on the interface only.

The first implementation uses TYPO3's HTTP stack (the Guzzle client factory and PSR-17 request factory provided by the core), so that proxy and TLS settings from `$GLOBALS['TYPO3_CONF_VARS']['HTTP']` apply, with a timeout of 10 seconds per request.

- Publishing a page sends `PUT`; on 404 it sends `POST`. Alternatives: `GET` before writing costs a request every time; always `POST` fails for existing pages.
- Publishing an item sends `POST`, which creates or replaces.
- Removing treats 404 as success, so that removal can be repeated.
- Response bodies are parsed only for the error message and violations; messages are shortened to a fixed length.

When the server's batch endpoint exists, a second implementation (or an additional batch method) replaces the per-unit requests; the outcomes stay the same.

### Publication record in its own table

Table `tx_fortletpublisher_publication`, without TCA (it is not edited in the backend):

| Column | Meaning |
|---|---|
| `source_table`, `source_uid`, `source_language` | the TYPO3 record that was published |
| `site`, `target` | site identifier and target identifier |
| `fortlet_id`, `kind` | the UUID used on the target and `page` or `item` |
| `published_at`, `checksum` | time and checksum of the last successful publication (0 and empty if none) |
| `failed_at`, `failure_kind`, `failure_message` | the last failed attempt, cleared on success |

Unique key: source table, uid, language and target. Table and uid stay inside the local database; they are never sent to a target.

A repository writes and reads these rows; a status service computes the status from a row and an optional current checksum (spec `publication-status`). Rows are not deleted when the source record is deleted, so that a later change can offer the removal from each target.

Alternative: storing the status in fields of `pages` and `tt_content` would need a column per target and would mix publishing state into content records.

### Checksum over canonical JSON

SHA-256 over a canonical JSON encoding: object keys sorted recursively, lists kept in order, `json_encode` with unescaped slashes and Unicode and preserved zero fractions. The checksum is computed from exactly the data handed to the client.

PHP arrays do not distinguish an empty object from an empty list. The data model handed to the client uses `stdClass` (or an equivalent) for objects that may be empty, and the canonical encoder treats `array_is_list()` arrays as lists and all other arrays as objects.

### Tests and CI

- Unit tests (PHPUnit) for target validation, the permission service, the canonical encoder and the client, with a mocked HTTP client and recorded answers of the Fortlet API.
- Functional tests (typo3/testing-framework, SQLite) for reading targets from a site configuration, the permission registration and the publication repository.
- CI jobs added to the existing workflow: PHP lint for 8.3 to 8.5, PHPStan, unit tests for TYPO3 13.4 and 14 on PHP 8.3 to 8.5, functional tests for one PHP version per TYPO3 version.

## Risks / Trade-offs

- [Permission options are added at runtime, not in `ext_localconf.php`] → A functional test checks that the backend user group form offers one option per configured identifier. If a TYPO3 version reads the options earlier, the fallback is to register them from the cached site configuration files directly.
- [A missing environment variable makes a target unusable without an obvious hint] → The registry reports the reason ("API key is empty") with site and identifier; later UI shows it.
- [Two sites use the same identifier with different labels] → The permission uses the first label found and lists the sites in its description.
- [The record can diverge from the server, for example when the server's storage is reset] → Accepted for now; the server's planned status endpoint allows a check later.
- [Canonical encoding and PHP's array semantics] → Unit tests with empty objects, empty lists, nested structures and Unicode.
- [Writing a page before its parent exists on the target fails] → Reported as a rejected outcome; ordering is handled by the publishing change.

## Migration Plan

New installation only: the table is created by the database analyzer, targets are added to the site configuration and the API keys to the environment. Nothing to roll back besides removing the extension and the table.

## Open Questions

- Whether a contract test against a running Fortlet server (for example in a CI service container) is worth its cost, or whether recorded answers are enough. This can be decided when the client is implemented.
