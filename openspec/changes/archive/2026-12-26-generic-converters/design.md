## Context

Converters implement `Converter` (name, validate, convert) and are collected by the tag `fortlet.converter` into `ConverterRegistry`, which keeps the last converter per name. `ReadsNoField` marks converters that read no field; the parser then refuses `field`. `OptionsConverter` checks the names of options, `RelatedIdsConverter` gives ids of records by uid and `table`. `RecordLanguage` gives the site language of the record being converted, `LanguageChain` the default uid of a translation and the language of a record, `LinkResolver` the address of a `t3://` link on the Fortlet site. The converter `siteSetting` and the single page entries read site settings with `$site->getSettings()->get()`.

Installations have written converters with these jobs for their own mappings. This change takes the parts that depend only on TYPO3 conventions.

## Goals / Non-Goals

**Goals:**
- Built-in converters for values that common TYPO3 templates read and that follow from core conventions.
- Mappings that use converters of the installation with the same names keep working while the installation moves to the built-ins.

**Non-Goals:**
- TypoScript constants or template records as a source of configuration. Site settings are the place TYPO3 13 and later give for such values; an installation that keeps a value in a constant can add a site setting.
- Output shapes that belong to one site's templates, such as an object per header layout.

## Decisions

- **New converters rather than options of `text` or `id` where the converter reads no field.** `firstText`, `siteSettingId`, `contentAnchor`, `sectionMenu`, `pagePath` and `joinedList` read no field or several. The parser decides per converter whether a field is read (`ReadsNoField`); an option that switches this would make the rule depend on options. `siteSettingId` extends `RelatedIdsConverter` like `id`, so `table` and the rules for which records give ids are the same.
- **`part` on `link` for target and email address.** These read the same link field as `link` and decode it the same way. `part: url` is the default and gives the present result. `email` and `mailto` give no value when the field is not an email link.
- **`label`:** `key` must start with `LLL:` and contain `%s`; `default` must start with `LLL:`. At least one is given. With `key`, an empty field gives the label `default` if given, else no value; a key without a label gives no value. Without `key`, a filled field gives its own text. The language is `RecordLanguage::of()`, so records of all languages use the default language, as for dates.
- **`contentAnchor`** gives a value only for records of `tt_content`: `c` and `LanguageChain::defaultUid()`, so a translation keeps the anchor of its default element, as links to it name it.
- **`sectionMenu`** follows the core section menu: elements of the page of the element, not of type `menu_section`, with "show in section menu" set, in their order. A translation lists the elements that have a translation in its language, with the translated titles, and elements of all languages. Options: `titleFields` (default `[header]`), the fields whose first filled value is the label; `excludeField`, a field that is not 0 for elements to leave out, such as the parent field of a container extension. Without `excludeField` no element is left out for its parent, because the core has no such field.
- **`pagePath`:** without options the mapped page, or for other tables the page the record is on; `page: siteRoot`; `setting: …`, a site setting that holds a page uid (an integer, or a string of digits). The path is resolved in the language of the record, as `link` does. A setting that is not set or names no page gives no value.
- **`htmlText`:** `htmlspecialchars` with double encoding off, so that entities stay. `softHyphen` names a marker that becomes `&shy;` before escaping. The converter does not change other markup rules.
- **Installation converters win.** The registry adds the built-in converters first and those of other packages after them, so the existing rule "last one per name" gives the installation's converter. The built-ins are known by their namespace. Alternative: refuse two converters with one name; this breaks every installation that already has a converter named like a new built-in, until it is changed.

## Risks / Trade-offs

- [An installation's converter with a new built-in name behaves differently] → it keeps its behaviour, since it replaces the built-in. Documented: remove the own converter to use the built-in one.
- [`sectionMenu` queries `tt_content` once per mapped element that uses it] → as the core menu does once per rendering; the menu is computed only when the element is published.
- [Titles in `titleFields` that the table does not have] → the query fails. The converter checks the fields against the table's TCA when the mapping is validated and reports unknown fields.

## Migration Plan

1. Release the converters. Mappings stay unchanged; installation converters with the same names win.
2. An installation replaces its own converters by the built-ins one by one: `linkTarget` by `{ as: link, part: target }`, `emailAddress` by `part: email` or `part: mailto`, `headerHtml` by `htmlText` with `softHyphen`, `pagePath` with a constant by `pagePath` with a site setting, and removes the classes it no longer needs.

## Open Questions

None.
