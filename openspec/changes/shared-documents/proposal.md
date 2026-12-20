# Proposal

## Why

Templates of a Fortlet site read data that is the same on every page, such as interface labels ("Menu", "Close menu", screen reader texts). The Fortlet server stores such data as named shared documents, one per locale, and hands them to every template (`PUT /api/v1/backend/shared/{name}?locale=…`). A document's name must be declared by the active template set. The extension cannot publish them yet, so these texts stay empty on the target.

## What Changes

- The mapping file gets an optional `shared` section: each entry names a shared document, the source that computes it, and whether it is per language (the default) or global.
- Built-in source `labels`: one or more TYPO3 translation files (XLIFF), read for the site language, merged in the given order (later files override earlier ones), and turned into a nested object by the dotted ids of their units (`label.menu.open` becomes `{ label: { menu: { open: … } } }`).
- An installation can register its own sources by name, as it can register converters.
- A document per language is published for each language of the site, with the language's locale, in the format used for pages (for example `de-DE`). A global document (`perLanguage: false`) is published once without locale and applies to every language; its source computes it for the site's default language.
- A console command `fortlet:shared:publish <site> [<target>]` publishes all of a site's shared documents, to one target or to all of them.
- A backend action does the same per target for editors: an entry in the publish buttons and in the context menu of the site's root page, offered only to users allowed to publish to that target.
- The result is reported per document and locale, with the server's message when it refuses one, for example a name the template set does not declare.
- `fortlet:mapping:check` also checks the `shared` section.

## Capabilities

### New Capabilities
- `shared-documents`: shared documents of a site: how the mapping file names them and their sources, the built-in labels source, publishing per language, the console command, the backend action and the reporting.

### Modified Capabilities
- `target-client`: a new request to publish a shared document for a locale.

## Impact

- `MappingParser`, `MappingConfiguration`: the `shared` section.
- New: `SharedSource` interface and registry, `LabelsSource`, `SharedPublisher`, `PublishSharedCommand`, a backend action in `PublishButtons`, the context menu and `PageActionController` (or a small controller of its own), labels in `locallang.xlf`.
- `TargetClient`, `HttpTargetClient`, `FakeTargetClient`: `publishShared()`.
- README section on shared documents.
- Requires a Fortlet server with shared documents, and a template set that declares the names.
