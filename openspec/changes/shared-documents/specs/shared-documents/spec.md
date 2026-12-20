## ADDED Requirements

### Requirement: Shared documents in the mapping file
The mapping file MAY list shared documents under `shared`, each with a name and a source given by `as`, plus the options of that source. A name SHALL consist of letters, digits, `-` and `_`. An unknown source or invalid options SHALL make the mapping file invalid, with the location of the problem.

#### Scenario: Labels from a translation file
- **GIVEN** the mapping file lists `shared: { lang: { as: labels, file: 'EXT:site/Resources/Private/Language/locallang.xlf' } }`
- **WHEN** the mapping file is read
- **THEN** the site has the shared document "lang" from that file

#### Scenario: Unknown source
- **WHEN** the mapping file lists `shared: { lang: { as: dictionary } }`
- **THEN** the mapping file is reported as invalid at `shared.lang.as`, naming the available sources

### Requirement: Labels from a translation file
The source `labels` SHALL read the given translation file for a site language, using the translations of that language and the source texts where a translation is missing. It SHALL nest the labels by the dotted parts of their ids. An id that is both a label and the start of longer ids SHALL be reported as a conflict, and the document SHALL NOT be published.

#### Scenario: Nested labels
- **GIVEN** a translation file with the units `label.menu.open` ("Open menu", German "Menü öffnen") and `label.menu.close` ("Close menu", no German translation)
- **WHEN** the labels are computed for the German site language
- **THEN** the document is `{ "label": { "menu": { "open": "Menü öffnen", "close": "Close menu" } } }`

#### Scenario: Conflicting ids
- **GIVEN** a translation file with the units `label.menu` and `label.menu.open`
- **WHEN** the labels are computed
- **THEN** the conflict is reported with both ids and the document is not published

### Requirement: Sources of the installation
An installation SHALL be able to register a source by name that computes a shared document for a site and a site language.

#### Scenario: Own source
- **GIVEN** the installation registers a source "footer" and the mapping file lists `shared: { footer: { as: footer } }`
- **WHEN** the site's shared documents are published
- **THEN** the document "footer" holds what that source computed

### Requirement: Publishing per language
The site's shared documents SHALL be published to a target for each language of the site, with the locale of that language in the format used for pages. Each document and locale SHALL be published on its own, and the result SHALL be reported for each, with the target's message when it refuses one.

#### Scenario: Two languages
- **GIVEN** a site with the languages German (`de-DE`) and English (`en-US`) and the shared document "lang"
- **WHEN** the shared documents are published to a target
- **THEN** "lang" is published once with the locale `de-DE` and once with `en-US`, each from that language's labels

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
