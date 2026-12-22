# shared-documents Specification

## Purpose

Defines the shared documents of a site, data that belongs to no page such as interface labels: how the mapping file lists them and the sources that compute them, how translation files become nested labels, and how the documents are published per language or for all locales from the console and the backend.

## Requirements

### Requirement: Shared documents in the mapping file
The mapping file MAY list shared documents under `shared`, each with a name, a source given by `as`, the options of that source, and `perLanguage` (true by default). A name SHALL consist of letters, digits, `-` and `_`. An unknown source or invalid options SHALL make the mapping file invalid, with the location of the problem.

#### Scenario: Labels from a translation file
- **GIVEN** the mapping file lists `shared: { lang: { as: labels, files: ['EXT:components/Resources/Private/Language/locallang.xlf', 'EXT:site/Resources/Private/Language/locallang.xlf'] } }`
- **WHEN** the mapping file is read
- **THEN** the site has the shared document "lang", per language, from those two files

#### Scenario: Unknown source
- **WHEN** the mapping file lists `shared: { lang: { as: dictionary } }`
- **THEN** the mapping file is reported as invalid at `shared.lang.as`, naming the available sources

### Requirement: Labels from translation files
The source `labels` SHALL read the given translation files for a site language, using the translations of that language and the source texts where a translation is missing. It SHALL merge the files in the given order, a later file overriding labels with the same id. It SHALL nest the labels by the dotted parts of their ids.

#### Scenario: Nested labels
- **GIVEN** a translation file with the units `label.menu.open` ("Open menu", German "Menü öffnen") and `label.menu.close` ("Close menu", no German translation)
- **WHEN** the labels are computed for the German site language
- **THEN** the document is `{ "label": { "menu": { "open": "Menü öffnen", "close": "Close menu" } } }`

#### Scenario: Several files
- **GIVEN** the files "components" and "site" in this order, both with the unit `label.search`, and only "components" with `label.close`
- **WHEN** the labels are computed
- **THEN** `label.search` holds the text from "site" and `label.close` the text from "components"

### Requirement: Conflicting label ids
An id that is both a label and the start of a longer id SHALL be resolved as TYPO3's `ArrayUtility::unflatten()` resolves it: in the order of the merged labels, the later one replaces the earlier. The conflict SHALL be reported as a warning naming both ids, and the document SHALL still be published.

#### Scenario: Conflicting ids
- **GIVEN** a translation file with the units `menu` ("Menu") and then `menu.title` ("Menu")
- **WHEN** the labels are published
- **THEN** the document holds `{ "menu": { "title": "Menu" } }`, as in TYPO3, the document is published, and the result carries a warning naming `menu` and `menu.title`

### Requirement: Sources of the installation
An installation SHALL be able to register a source by name that computes a shared document for a site and a site language.

#### Scenario: Own source
- **GIVEN** the installation registers a source "footer" and the mapping file lists `shared: { footer: { as: footer } }`
- **WHEN** the site's shared documents are published
- **THEN** the document "footer" holds what that source computed

### Requirement: Publishing per language or globally
A shared document per language SHALL be published to a target for each language that the target publishes, with the locale of that language in the format used for pages. A global document SHALL be published once without locale, computed for the site's default language. Each document and locale SHALL be published on its own, and the result SHALL be reported for each, with the target's message when it refuses one.

#### Scenario: Two languages
- **GIVEN** a site with the languages German (`de-DE`) and English (`en-US`), a target that publishes both, and the shared document "lang"
- **WHEN** the shared documents are published to the target
- **THEN** "lang" is published once with the locale `de-DE` and once with `en-US`, each from that language's labels

#### Scenario: Language the target does not publish
- **GIVEN** the same site and a target that publishes German only
- **WHEN** the shared documents are published to that target
- **THEN** "lang" is published with the locale `de-DE` only

#### Scenario: Global document
- **GIVEN** the shared document "settings" with `perLanguage: false` on a site with two languages
- **WHEN** the shared documents are published to a target
- **THEN** "settings" is published once, without locale

#### Scenario: Name the template set does not declare
- **WHEN** the target refuses "lang" because its template set does not declare it
- **THEN** the result for "lang" names the refusal and the target's message, and other documents are still published

### Requirement: Publishing from the console
The command `fortlet:shared:publish <site> [<target>]` SHALL publish the site's shared documents to the given target, or to all targets of the site. It SHALL list the result for each target, document and locale, and SHALL end with a non-zero exit code when one of them failed.

#### Scenario: All targets
- **GIVEN** a site with two targets and one shared document in two languages
- **WHEN** the command runs without a target
- **THEN** four results are listed and the exit code is 0 when all succeeded

#### Scenario: Site without shared documents
- **WHEN** the command runs for a site whose mapping file lists no shared documents
- **THEN** it says so and ends with exit code 0

### Requirement: Publishing from the backend
On the site's root page, the publish buttons and the context menu SHALL offer to publish the site's shared documents to each target the user may publish to, when the mapping file lists shared documents. The permission SHALL be checked again on the server. The editor SHALL see the result as a message.

#### Scenario: Editor publishes labels
- **GIVEN** an editor allowed to publish to "Preview" opens the site's root page
- **WHEN** they choose to publish the shared documents to "Preview"
- **THEN** the documents are published and a message reports the result

#### Scenario: Other pages
- **WHEN** an editor opens a page that is not the site's root page
- **THEN** no action for shared documents is offered
