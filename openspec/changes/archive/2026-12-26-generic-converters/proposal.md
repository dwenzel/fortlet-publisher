## Why

Installations write their own converters for values that templates written for TYPO3 expect and that come from plain TYPO3 conventions: a label from a language file, the first filled field of several, the anchor `c<uid>` of a content element, the target of a link field, the address of an email link, the page a site setting names, a section menu. Each installation writes them again. The publisher already knows the record's language, link fields, related ids and site settings, so these converters fit its built-ins and keep the mapping of a site small.

## What Changes

- New built-in converters:
  - `label`: a label of a language file (`LLL:`) in the language of the record, by a key that holds the field's value (`key: 'LLL:…:type.%s'`), or as the default for an empty field (`default: 'LLL:…'`).
  - `firstText`: the first of several fields that holds text (`fields: [nav_title, title]`).
  - `contentAnchor`: the anchor of a content element, `c` and the uid of its element in the default language.
  - `joinedList`: one list of the lists that the properties in `data` give, in their order.
  - `sectionMenu`: the links `{url, label}` to the elements of the element's page that are shown in section menus.
  - `pagePath`: the address of a page on the Fortlet site: the mapped page or the page holding the element, the site's root page (`page: siteRoot`), or the page a site setting names (`setting: …`).
  - `siteSettingId`: the Fortlet id of the record a site setting names by its uid (`setting: …, table: …`).
  - `htmlText`: text as HTML for templates that print it unescaped: special characters escaped, entities kept; with `softHyphen: '--'` that marker becomes a soft hyphen.
- New option `part` of the converter `link`: `target` gives the link's target, `email` the address of an email link without `mailto:` and parameters, `mailto` the same address as a `mailto:` link.
- A converter of the installation that has the name of a built-in converter replaces it, so an installation's own converters with these names keep working until it removes them.
- Configuration comes from the mapping file and the site settings only. TypoScript constants and template records are not read.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `content-mapping`: the built-in converters above, the option `part` of `link`, and the precedence of an installation's converters over built-ins with the same name.

## Impact

- New classes in `Classes/Mapping/Converter/`; `LinkConverter` gets the option `part`; `ConverterRegistry` orders converters so that those of the installation win.
- Unit tests for the converters without database access; functional tests for `label`, `sectionMenu`, `pagePath`, `siteSettingId` and the registry.
- `Documentation/Mapping/Converters.rst`, `README.md`, `CHANGELOG.md`.
- No change for mappings that do not use the new names or the option `part`.
- Out of scope: converters whose output shape is a site's own (headlines by layout, a label inside a paragraph), and converters that read TypoScript.
