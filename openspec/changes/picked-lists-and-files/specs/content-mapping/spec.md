## ADDED Requirements

### Requirement: Ids of translations
With the option `translated: true`, `ids` and `id` SHALL give, for a record mapped in a language other than the default, the ids of the related records in that language, in the order of the relation. A published translation SHALL give its id. Without one, the fallbacks of the site language SHALL be tried in order; in a `strict` language the record SHALL be left out. In the default language, the option SHALL change nothing.

#### Scenario: Picked pages of a translated element, strict language
- **GIVEN** the site language English has the fallback type `strict`, and a translated element in English picks the pages 12 and 7, of which page 12 has an English translation 112 and page 7 has none
- **WHEN** the element is published with `{ field: selected_pages, as: ids, translated: true }`
- **THEN** the property holds only the id of page 112

#### Scenario: Picked pages of a translated element, with fallback
- **GIVEN** the site language English has the fallback type `fallback` with the fallback to the default language, and the same picks
- **WHEN** the element is published with `translated: true`
- **THEN** the property holds the ids of page 112 and page 7

#### Scenario: Element in the default language
- **GIVEN** an element in the default language picks the pages 12 and 7
- **WHEN** it is published with `translated: true`
- **THEN** the property holds the ids of the pages 12 and 7

### Requirement: Plain text from markup
With the option `stripTags: true`, the converter `text` SHALL remove all markup from the value, decode character entities, and collapse runs of white space to one space, trimmed at both ends. A value that is empty afterwards SHALL leave the property out.

#### Scenario: Teaser text with markup
- **GIVEN** the field `teaser_text` holds `<p>Emissions of CO<sub>2</sub> &amp; methane</p>`
- **WHEN** it is mapped with `{ field: teaser_text, as: text, stripTags: true }`
- **THEN** the property is "Emissions of CO2 & methane"

#### Scenario: Only markup
- **WHEN** a field holding `<p>&nbsp;</p>` is mapped with `stripTags: true`
- **THEN** the property is left out

#### Scenario: Invalid option value
- **WHEN** a mapping file gives `stripTags` a value other than `true` or `false`
- **THEN** the mapping file is invalid and the problem names the property
