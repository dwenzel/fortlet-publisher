# Fortlet Publisher

TYPO3 extension that publishes content as pure data to one or more Fortlet
targets, for example a preview and a production server.

Fortlet is a frontend server that stores pages and items and renders them with
a template set. This extension maps TYPO3 content to the page and item types of
that template set and sends the data, without HTML, to the Fortlet backend API.

Status: early development. Pages can be published one at a time from the page
tree, the edit form, the page module and the list module; only their structure
is sent so far, not their content.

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

## Publishing a page

### From the page tree

The context menu of a page offers a submenu "Fortlet" with "Publish to
<target>" and "Remove from <target>" for every usable target of the page's site
the user may publish to. Each entry affects only this page, not its subpages or
content. A notification reports the outcome; if the target rejects the page,
its validation messages are shown. The API key never appears in a message.

A page can be published once its parent page is on the target; the root page
of the site comes first. Removing a page that still has subpages on the target
is refused by the target.

Publishable are all page types except links, shortcuts, mount points, backend
sections, spacers, folders and recycler pages, in the default language, not
hidden. Page types added by the installation are publishable without
configuration. Pages below a folder are rejected by the target, because the
folder is not published.

### From the header bar

The header bar of the edit form of a page, the page module and the list module
has two buttons. In the edit form they act on the edited page, in the modules
on the page selected in the page tree.

- "Publish" lists every usable target the user may publish to, each with the
  page's state there: not published, published, edited since publication, or
  last attempt failed. It is missing for pages that cannot be published.
- "Unpublish" lists the targets the page is published on. It is shown also for
  a page that can no longer be published, for example after it was hidden.

The buttons appear only for a single stored page in the default language, not
for translations, content elements or forms with several records. In the edit
form, a page with unsaved changes is not published; the user is asked to save
first. After an action the view reloads and shows the new state.

### Status

The page tree shows for each page with a publication record, per target the
user may publish to: published, edited since its publication (the page was
saved after it was published), or the last attempt failed. Tree and
buttons use the same rules. The status is read from the local records only;
loading the tree or the buttons sends no requests to targets.

## Page data

Until the content mapping is available, the extension sends only the
structure of a page: id, parent, name, slug (the last segment of the URL
path), the root flag, title and description as metadata, and on the root page
the locale of the site's default language. No page type, data or slots are
sent, so the target uses its default page type.

The page data comes from the service
`Dwenzel\FortletPublisher\Mapping\PageMapper`. An installation can provide
its own implementation by aliasing the interface in its `Services.yaml`:

```yaml
services:
  Dwenzel\FortletPublisher\Mapping\PageMapper:
    alias: MyVendor\MySitepackage\Fortlet\MyPageMapper
    public: true
```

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
