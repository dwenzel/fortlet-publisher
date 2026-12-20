## Context

The Fortlet server stores named shared documents (`PUT`, `GET`, `DELETE /api/v1/backend/shared/{name}[?locale=…]`, `GET /api/v1/backend/shared` lists them, all with the API key). The body is a JSON object. The name must be declared in the active template set's manifest (`shared`), otherwise the server answers 400 and names the declared names. Locales are spelled as for pages; a document without a locale applies to every locale. When a page is rendered, each shared name gets the document of the page's effective locale, else the one without locale, else an empty object. Changes apply to the next render; pages need no republishing. There is no fingerprint yet.

In TYPO3, interface labels typically live in XLIFF files of a site package and are read with the localization factory for a language.

## Goals / Non-Goals

**Goals:**
- Publish a site's shared documents per language from a declaration in the mapping file.
- Provide labels from a translation file out of the box, and let installations add other sources.
- Let deployments publish from the console and editors from the backend.

**Non-Goals:**
- Removing shared documents from a target. A document no longer listed stays on the target until removed there; a later change can add removal.
- Status in the page tree or skipping unchanged documents. The server has no fingerprint for them yet.
- Merging documents on the server. A page gets the whole document of its locale, else the whole global one; labels from several files are merged by the source before publishing.

## Decisions

### Declared in the mapping file

The mapping file already describes what a site sends to its targets, and the template set decides which shared names exist. Listing them next to page and content types keeps one place to read and check:

```yaml
shared:
  lang:
    as: labels
    files:                      # merged in this order, later files override
      - 'EXT:components/Resources/Private/Language/locallang.xlf'
      - 'EXT:site/Resources/Private/Language/locallang.xlf'
  settings:
    as: footer                  # a source of the installation
    perLanguage: false          # global: one document without locale
```

Labels often come from more than one package: component libraries bring their own, and the site package adds or overrides some. TYPO3 sites that render with Handlebars typically merge such files in a configured order, so the source takes a list in the same order.

### Per language by default, global on request

Most shared data is text and therefore per language. Data that is the same in every language (settings, identifiers) is published once without locale; the server applies it to every language that has no document of its own. `perLanguage: false` computes it for the site's default language, so a source needs no second code path.

### Sources like converters

A `SharedSource` has a name, validates its options and computes a document for a site and a site language. Sources are autoconfigured services collected in a registry, as converters are. The built-in `labels` source uses TYPO3's `LocalizationFactory` with the language's locale, so translation files of other languages (`de.locallang.xlf`) and overrides apply as in TYPO3.

### One request per document and locale

Each pair is a request of its own, and a refusal of one does not stop the others. The result lists each pair, so a missing declaration in the template set is visible at once.

### Backend action on the root page

Shared documents belong to the site, so the action is offered on the site's root page only, next to publishing the page, per target and only for targets the user may publish to. It reuses the permission check and message handling of page publishing.

## Risks / Trade-offs

- [Size] → The server accepts JSON bodies up to its general limit (100 kB by default). A large translation file may exceed it; the refusal is reported. The README mentions it.
- [Forgotten publish] → Labels change with deployments. Without a status, a deployment step must run the console command; the README shows it.
- [Names in templates] → Templates refer to labels by the nested ids, so renaming ids in the translation file changes what the templates find. This is the same in TYPO3.

## Migration Plan

None. Mapping files without `shared` behave as before.
