# Fortlet Publisher

TYPO3 extension that publishes content as pure data to one or more Fortlet
targets, for example a preview and a production server.

Fortlet is a frontend server that stores pages and items and renders them with
a template set. This extension maps TYPO3 content to the page and item types of
that template set and sends the data, without HTML, to the Fortlet backend API.

Status: early development. Nothing is usable yet.

## Planned features

- Publish pages and records automatically in batches, or explicitly by an editor.
- Each publication carries all the data it needs.
- Configurable mapping from TYPO3 content (content elements, records and their
  subtypes) to Fortlet type names. TYPO3 internals do not appear in the
  published data.
- Deterministic UUIDs (version 5) derived from table and uid, so that
  republishing addresses the same page or item.
- Several targets, each with its own URL and API key.

## Requirements

- TYPO3 13.4 LTS or 14
- PHP 8.3, 8.4 or 8.5

## Installation

```bash
composer require dwenzel/fortlet-publisher
```

Extension key: `fortlet_publisher`

## Configuration

### Targets

Each site declares the Fortlet servers it publishes to in its site
configuration (`config/sites/<site>/config.yaml`), next to an id namespace:

```yaml
fortletIdNamespace: 3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10
fortletTargets:
  - identifier: preview
    label: Preview
    baseUrl: 'https://preview.example.org'
    apiKey: '%env(FORTLET_PREVIEW_KEY)%'
  - identifier: production
    label: Production
    baseUrl: 'https://fortlet.example.org'
    apiKey: '%env(FORTLET_PRODUCTION_KEY)%'
```

- `identifier`: unique within the site; lowercase letters, digits, `-` and `_`.
  It also names the permission to publish to the target (see below).
- `label`: shown to editors; defaults to the identifier.
- `baseUrl`: absolute `http` or `https` URL of the Fortlet server.
- `apiKey`: the key the server expects in the `X-Api-Key` header. Use an
  `%env()%` placeholder and set the variable in the environment of the web
  server and the CLI, so that the key is neither in files under version control
  nor in the database. TYPO3 stores the resolved site configuration in its core
  cache; flush the caches after changing a variable.

A target with an invalid entry, or with an API key that is empty after the
placeholder is resolved, cannot be used. The reason names the site and the
target.

### Id namespace

`fortletIdNamespace` is a UUID, required when the site has targets. The ids of
published pages and items are derived from it (UUID version 5 of the namespace
and the record), so that publishing a record again addresses the same page or
item on every target. Generate it once per site, for example with
`uuidgen | tr A-Z a-z`.

- Keep it when the database is copied to another installation that should keep
  addressing the same content on the targets.
- Use a different one for an installation that publishes to the same server but
  must not overwrite the content of the first, for example a test copy.
- Changing it gives every record a new id; what was published under the old ids
  stays on the targets until it is removed.

### Permissions

Admins may publish to every target. Other backend users need the permission
for the target's identifier, granted through a backend user group (Access
Lists, section "Fortlet Publisher: publish to target"). The permission applies
to every site with a target of that identifier; which pages a user can reach
still follows from the user's page mounts. Only usable targets are offered in
the list.

## Development

The tests and static analysis run with Composer:

```bash
composer install
composer test:unit
composer test:functional
composer phpstan
```

Functional tests use SQLite and need the `pdo_sqlite` PHP extension.

## License

GPL-2.0-or-later
