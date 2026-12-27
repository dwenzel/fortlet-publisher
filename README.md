# Fortlet Publisher

TYPO3 extension that publishes content as pure data to one or more Fortlet
targets, for example a preview and a production server.

[Fortlet](https://github.com/dwenzel/fe-server) is a server that stores pages
and items and delivers them as a website, rendered with a template set. This
extension maps TYPO3 content to the page and item types of that template set
and sends the data to the Fortlet backend API.

Status: early development; current release 0.2.0. See [CHANGELOG.md](CHANGELOG.md).

## Features

- Publish pages from the page tree, the edit form, the page module and the list
  module: alone, with their translations, or with their subpages.
- Map page types, single pages (by a site setting or id), content elements and records to Fortlet types in a YAML file
  per site. TYPO3 internals do not appear in the published data.
- Publish records that appear on many pages, such as contacts, once.
- Use several targets per site, each with its own address, API key, languages
  and way of receiving files.
- See in the page tree what is published and what was edited since.
- Publish and remove pages at their start and end times, and send larger jobs
  in batches, with a scheduled command.

## Requirements

- TYPO3 13.4 LTS or 14
- PHP 8.3, 8.4 or 8.5
- a Fortlet server 0.1 or later; language menus need Fortlet 0.8 or later

## Installation

```bash
composer require dwenzel/fortlet-publisher
vendor/bin/typo3 extension:setup -e fortlet_publisher
```

Run the second command again after each update. Extension key:
`fortlet_publisher`

Without Composer, the extension is available in the
[TYPO3 Extension Repository](https://extensions.typo3.org/extension/fortlet_publisher).

Then configure a target in the site configuration, see
[Installation](Documentation/Installation/Index.rst).

## Documentation

The manual is in the folder [Documentation](Documentation/Index.rst):

- [Introduction](Documentation/Introduction/Index.rst)
- [Installation](Documentation/Installation/Index.rst)
- [Configuration](Documentation/Configuration/Index.rst): targets, files,
  languages, permissions
- [For editors](Documentation/Editors/Index.rst)
- [Administration](Documentation/Administration/Index.rst): scheduled command,
  shared documents, troubleshooting
- [Mapping](Documentation/Mapping/Index.rst)
- [For developers](Documentation/Developer/Index.rst)

Documentation of the server: <https://dwenzel.github.io/fe-server/>

## Development

The tests and static analysis run with Composer:

```bash
composer install
composer test:unit
composer test:functional
composer phpstan
```

Functional tests use SQLite and need the `pdo_sqlite` PHP extension.

Render the manual with Docker; the result is in
`Documentation-GENERATED-temp/Index.html`:

```bash
docker run --rm --pull always -v $(pwd):/project -it \
  ghcr.io/typo3-documentation/render-guides:latest --config=Documentation
```

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).
