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

## License

GPL-2.0-or-later
