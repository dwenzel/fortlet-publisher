# content-mapping Specification

## Purpose

Defines how a site's mapping file turns TYPO3 pages and their content elements into Fortlet page types, items, slots and data: the file and its validation, page and item types, slots fed from columns, nested content and relations, converters for field values, rich text and links, content that is left out, and the check against the types a target defines.

## Requirements

### Requirement: Mapping file per site
A site SHALL be able to name a mapping file in its site configuration, as an extension path or a path relative to the project root. The file SHALL define which Fortlet page type each page type gets, which Fortlet item type each content type gets, which slots are fed from which columns, and which data properties come from which fields. A site without a mapping file SHALL be published with the structure-only mapping.

#### Scenario: Site with a mapping file
- **GIVEN** the site configuration names a mapping file that maps standard pages to the Fortlet page type "article"
- **WHEN** a standard page of the site is published
- **THEN** the page document has the type "article"

#### Scenario: Site without a mapping file
- **WHEN** a page of a site without a mapping file is published
- **THEN** the page document has no type, data or slots

### Requirement: Invalid mapping file
A mapping file that is missing, cannot be parsed, or does not follow the format SHALL make the site's pages not publishable. The reason SHALL name the file and the location of the first problem in it. Nothing SHALL be sent.

#### Scenario: Unknown converter
- **GIVEN** the mapping file uses a converter name that does not exist for the property "intro" of the content type "text"
- **WHEN** a page of the site is published
- **THEN** the editor is told that the mapping file is invalid, with the file and the location of "intro", and nothing is sent

#### Scenario: File not found
- **WHEN** the configured mapping file does not exist
- **THEN** the editor is told that the mapping file was not found, and nothing is sent

### Requirement: Page type and data
A page SHALL get the Fortlet page type configured for its page type, or the configured default. Its data SHALL contain exactly the configured properties, each computed from the page record by its converter. Properties whose value is empty SHALL be left out.

#### Scenario: Configured page type
- **GIVEN** the mapping gives event pages the type "event" with the property "start" from the event's start date
- **WHEN** an event page starting on 2027-03-01 is published
- **THEN** the document has the type "event" and the data contains "start" as an ISO 8601 date

#### Scenario: Page type without own mapping
- **GIVEN** the mapping has a default page mapping and none for the page's type
- **WHEN** the page is published
- **THEN** the default page mapping is used

### Requirement: Content elements as items in slots
Each slot of a page mapping SHALL name the column it is fed from. The content elements of that column SHALL be sent in their order as items embedded in the slot. Each item SHALL get the Fortlet item type and data configured for its content type, a name for editors taken from its header, and an id derived deterministically from its record.

#### Scenario: Two columns
- **GIVEN** the page mapping feeds the slot "main" from the main column and "aside" from the side column
- **WHEN** a page with two text elements in the main column and one in the side column is published
- **THEN** "main" holds the two items in their order and "aside" holds one

#### Scenario: Stable ids
- **WHEN** a page is published twice without changes
- **THEN** its items have the same ids both times

### Requirement: Nested content
A content mapping SHALL be able to declare slots of its own, fed from content elements that belong to it: elements that name it as parent in a configured field, optionally restricted to a column, or child records of a configured relation field. Nested items SHALL be mapped by the same rules as items of the page.

#### Scenario: Container element
- **GIVEN** the content type "two columns" has the slots "left" and "right", fed from elements that name it as parent, in the columns 201 and 202
- **WHEN** a page with such an element holding one text on each side is published
- **THEN** the item of the element has one item in "left" and one in "right"

#### Scenario: Inline child records
- **GIVEN** the content type "accordion" has the slot "panels" fed from its inline child records, mapped to the item type "panel"
- **WHEN** a page with an accordion of three panels is published
- **THEN** the accordion item holds three "panel" items in their order

### Requirement: Included content
A content mapping SHALL be able to declare that a content element is replaced by the content elements it refers to, in their order. The included elements SHALL be mapped by their own content mappings and get ids derived from both the including and the included record, so the same element can be included on several pages.

#### Scenario: Element that refers to other elements
- **GIVEN** a page has an element that refers to two text elements of another page
- **WHEN** the page is published
- **THEN** the slot holds two text items at the position of the referring element

### Requirement: Converters
The value of a data property SHALL be computed by a named converter from one or more fields of the record. The extension SHALL provide converters for text, integers, numbers, booleans, dates, file sizes, lists of lines, rich text, links, values of a FlexForm field by path, related records mapped to a list of objects, and fixed values. An installation SHALL be able to register its own converters by name.

#### Scenario: Related records
- **GIVEN** the property "contacts" of the content type "contact" is mapped from a relation field to a list of objects with "name" and "email"
- **WHEN** a contact element referring to two addresses is published
- **THEN** its data contains "contacts" with two objects in the order of the relation

#### Scenario: Value from a FlexForm
- **GIVEN** the property "limit" is mapped from the path "settings.limit" of the element's FlexForm as an integer
- **WHEN** an element with the FlexForm value "5" is published
- **THEN** its data contains "limit" with the number 5

#### Scenario: Converter of the installation
- **GIVEN** the installation registers a converter "rating" and the mapping uses it for the property "stars"
- **WHEN** an element is published
- **THEN** "stars" holds the value returned by that converter

### Requirement: Rich text and links
Rich text SHALL be published as markup. Links to pages of the same site SHALL become the page's path on the Fortlet site, links to pages of other sites their public URLs, and links to files the file's absolute address on the target's base address for files. External, mail and phone links SHALL stay as they are. Links that cannot be resolved SHALL be removed with their text kept. The link converter SHALL resolve single link fields by the same rules.

#### Scenario: Link to a page of the same site
- **GIVEN** a text links to the page "Team" with the URL path `/about/team`
- **WHEN** the text is published
- **THEN** the link points to `/about/team`

#### Scenario: Link to a deleted page
- **GIVEN** a text links to a page that was deleted
- **WHEN** the text is published
- **THEN** the link is removed and its text remains

#### Scenario: Link to a file
- **GIVEN** the target sets `fileBaseUrl: https://cms.example.org` and a text links to the file `/fileadmin/report.pdf`
- **WHEN** the text is published to that target
- **THEN** the link points to `https://cms.example.org/fileadmin/report.pdf`

### Requirement: Content that is left out
Content elements that are hidden, outside their start and end time, restricted to user groups, deleted, or of a content type the mapping does not cover SHALL NOT be published, nor SHALL the content nested in them. The outcome of a publication SHALL tell the editor how many elements were left out and for which reasons.

#### Scenario: Hidden element
- **WHEN** a page with one visible and one hidden text element is published
- **THEN** the slot holds one item

#### Scenario: Content type without mapping
- **GIVEN** the mapping covers text elements but not forms
- **WHEN** a page with a text and a form is published
- **THEN** only the text is sent, and the success message says that one element was left out because its type has no mapping

### Requirement: Check against the target's types
Before a page is sent, the page type, the item types and the slot names it uses SHALL be checked against the type definitions the target lists. A page using a type or a slot the target does not define SHALL NOT be sent; the editor SHALL be told which type or slot is missing. If the target's types cannot be read, nothing SHALL be sent and the editor SHALL be told that the target is unreachable.

#### Scenario: Item type the target does not know
- **GIVEN** the mapping maps quotes to the item type "quote", and the target defines no such type
- **WHEN** a page with a quote is published
- **THEN** nothing is sent, and the editor is told that the target does not define the item type "quote"

### Requirement: Checking a mapping from the console
A console command SHALL check the mapping file of a given site and report every problem with its location. Given a target as well, it SHALL also check all page types, item types and slots of the mapping against the target's type definitions. It SHALL end with a non-zero exit code when it found a problem.

#### Scenario: Mapping that fits the target
- **WHEN** the command checks a valid mapping against a target that defines all its types and slots
- **THEN** it reports no problems and ends with exit code 0

#### Scenario: Slot missing on the target
- **WHEN** the mapping feeds a slot "aside" of the page type "article", and the target's "article" has no slot "aside"
- **THEN** the command reports the missing slot and ends with a non-zero exit code

### Requirement: Objects from the same record
The extension SHALL provide the converter `object`, which builds an object from the properties given in its option `data`, mapped from the same record. Such properties MAY again use `object`. An `object` property SHALL name no field.

#### Scenario: Object from fields of the same record
- **GIVEN** the page property "pageTitle" is mapped as `object` with data `headlineH1` as `object` with data `headline: title`
- **WHEN** the page "About us" is published
- **THEN** its data contains `pageTitle: {headlineH1: {headline: "About us"}}`

### Requirement: Values from a table
The extension SHALL provide the converter `map`, which returns the entry of its option `values` for the field's value, otherwise its option `default`; without a matching entry and without `default`, the property SHALL be left out. An entry or the default MAY be a list of plain values; an empty list SHALL leave the property out. With the option `list`, each comma-separated part SHALL be looked up, giving the list of the entries found.

#### Scenario: Value from a table
- **GIVEN** the property "modifier" is mapped from the field `imageorient` as `map` with values `0: above`, `25: right` and default `above`
- **WHEN** elements with the values 25 and 17 are published
- **THEN** the first has `modifier: "right"` and the second `modifier: "above"`

#### Scenario: Value not in the table without default
- **GIVEN** the property "variant" is mapped as `map` with values `1: wide` and no default
- **WHEN** an element with the value 2 is published
- **THEN** its data has no property "variant"

#### Scenario: List as entry
- **GIVEN** the property "hide" is mapped from the field `layout` as `map` with values `0: []` and `4: [email, phone]`
- **WHEN** elements with the layouts 4 and 0 are published
- **THEN** the first has `hide: ["email", "phone"]` and the second has no property "hide"

#### Scenario: List of values
- **GIVEN** the property "kinds" is mapped as `map` with `list: true` and values `300: news`, `302: event`
- **WHEN** an element with the value "302,300,999" is published
- **THEN** its data contains "kinds" with `["event", "news"]`

### Requirement: Presence of a value
The extension SHALL provide the converter `present`, which is `true` when the field holds a value other than an empty or blank text or `0`, and `false` otherwise.

#### Scenario: Presence of a value
- **GIVEN** the property "contentText" is mapped from `bodytext` as `present`
- **WHEN** an element with text and an element with an empty text are published
- **THEN** the first has `contentText: true` and the second `contentText: false`

### Requirement: Properties without a field
A property SHALL name no field when its converter reads none, and SHALL name one otherwise. Problems with fields and converter options SHALL be reported by the file check with the location of the property.

#### Scenario: Missing options and fields
- **WHEN** the mapping file maps a property as `map` without `values`, as `object` without `data`, as `object` with a `field`, or as `text` without a `field`
- **THEN** the file is reported as invalid, with the location of each property

### Requirement: Values from site settings
The built-in converter `siteSetting` SHALL compute the value of the site setting named by its option `setting`, by a dotted path, for the site's root page. For every other page it SHALL compute no value, so that a value configured from a site setting is carried only by the root page. It reads no field. A missing setting SHALL be no value.

#### Scenario: Setting on the root page
- **GIVEN** the site settings hold `footer.folder: 6` and the mapping uses `{ as: siteSetting, setting: footer.folder }`
- **WHEN** the site's root page is mapped
- **THEN** the value is 6

#### Scenario: Other pages
- **WHEN** a page below the root is mapped with the same property
- **THEN** the property has no value

### Requirement: Ids of related records
The extension SHALL provide the converters `ids` and `id`. `ids` SHALL return the Fortlet ids of the records related through the field, in the order of the relation; `id` SHALL return the first of them. With the option `table`, the value SHALL be read as a comma-separated list of uids of that table, as FlexForms store it. Without any record, the property SHALL be left out.

#### Scenario: Categories of a page
- **GIVEN** the page property "categories" is mapped from the field `categories` as `ids`
- **WHEN** a page with the categories 4 and 9 is published
- **THEN** its data contains "categories" with the Fortlet ids of the categories 4 and 9

#### Scenario: Uids from a FlexForm
- **GIVEN** a property mapped from a FlexForm path as `ids` with `table: sys_category`
- **WHEN** an element whose FlexForm value is "9,4" is published
- **THEN** the property holds the ids of the categories 9 and 4, in this order

#### Scenario: First record
- **GIVEN** a property mapped from a FlexForm path as `id` with `table: pages`
- **WHEN** an element whose FlexForm value is "2,5" is published
- **THEN** the property holds the id of page 2

### Requirement: Which related records give ids
Only records that would be published SHALL give ids: records that are deleted, hidden or outside their time window SHALL be left out. A translated record SHALL give the id of its record in the default language, and each id SHALL appear once.

#### Scenario: Hidden record
- **GIVEN** a page with the categories 4 and 9, of which 9 is hidden
- **WHEN** the page is published
- **THEN** "categories" holds only the id of category 4

#### Scenario: Translated category
- **GIVEN** a translated page related to the translation of category 4
- **WHEN** the page is published
- **THEN** "categories" holds the id of category 4

### Requirement: FlexForm values converted with options
The option `convert` of the converter `flexform` SHALL accept, besides a converter name, a property mapping without field, such as `{ as: map, values: {...} }`. The FlexForm value SHALL then be converted by that mapping with its own options, and its problems SHALL be reported at the location of `convert`.

#### Scenario: Value from a FlexForm converted with options
- **GIVEN** the property "variant" is mapped from the path "settings.variant" with `convert: { as: map, values: { 1: wide } }`
- **WHEN** an element with the FlexForm value "1" is published
- **THEN** its data contains "variant" with "wide"

#### Scenario: Unknown option of the inner converter
- **WHEN** a mapping file gives `convert: { as: integer, values: { 1: wide } }`
- **THEN** the mapping file is invalid, and the problem names the option at the location of `convert`

### Requirement: Types of selections are checked
The types a selection picks SHALL be checked against the target's type definitions like the other types a page uses: page types for selections of pages, item types for selections of items. Before sending, the types in the selections of the document SHALL be checked. The console check against a target SHALL check every type a selection can pick: its fixed types, the `values` of a `map` its types come from, and its fallback.

#### Scenario: Selection of a type the target does not know
- **GIVEN** a teaser list selects pages of the types `news` and `event`, and the target defines no page type `event`
- **WHEN** a page with that list is published
- **THEN** nothing is sent, and the editor is told that the target does not define the page type "event"

#### Scenario: Type a selection can pick missing on the target
- **WHEN** the console command checks a mapping whose selection takes its types from a `map` with the value "event", against a target that defines no page type "event"
- **THEN** the command reports the missing page type with the location of the selection and ends with a non-zero exit code

### Requirement: Entries of fields that are set
The extension SHALL provide the converter `flags`, which reads no field. Its option `values` names fields of the same record, each with an entry: a plain value or a list. The converter SHALL give the entries of the fields that hold a value other than an empty or blank text or `0`, in the order of `values` and without repeats. When no field holds a value, the property SHALL be left out.

#### Scenario: Two fields set
- **GIVEN** the property "hide" is mapped as `flags` with values `no_image: [picture, eventDate]` and `no_text: text`
- **WHEN** an element with both checkboxes set is published
- **THEN** its data contains `hide: ["picture", "eventDate", "text"]`

#### Scenario: One field set
- **WHEN** an element with only `no_text` set is published
- **THEN** its data contains `hide: ["text"]`

#### Scenario: No field set
- **WHEN** an element with neither checkbox set is published
- **THEN** its data has no property "hide"

#### Scenario: Entries without repeats
- **GIVEN** the values `a: [x, y]` and `b: [y, z]`
- **WHEN** an element with `a` and `b` set is published
- **THEN** the property is `["x", "y", "z"]`

### Requirement: Date and time of day from two fields
The converter `date` SHALL accept the option `time`, a field of the same record that holds the time of day in seconds since midnight. The time SHALL be added to the date in the installation's time zone, and the value SHALL be an ISO 8601 date-time with offset. A time of `0`, an empty time or a value of 86400 or more SHALL count as not set and leave the property out. `time` SHALL be used only with the format `datetime`.

#### Scenario: Date with a time of day
- **GIVEN** the property "startTime" is mapped from `start_date` as `date` with `time: start_time`, and the installation's time zone is Europe/Berlin
- **WHEN** a page with the start date 2027-03-12 and the start time 36000 is published
- **THEN** its data contains `startTime: "2027-03-12T10:00:00+01:00"`

#### Scenario: Offset of summer time
- **WHEN** a page with the start date 2027-07-12 and the start time 36000 is published
- **THEN** its data contains `startTime: "2027-07-12T10:00:00+02:00"`

#### Scenario: Time not set
- **WHEN** a page with a start date and the start time 0 is published
- **THEN** its data has no property "startTime"

#### Scenario: Time with the format date
- **WHEN** the mapping file maps a property as `date` with `time` and the format `date`
- **THEN** the file is reported as invalid, with the location of the property

### Requirement: Fallback field for a date
The converter `date` SHALL accept the option `fallback`, a field of the same record that is read when the property's own field holds no date. The option `time` SHALL apply to the date that is read.

#### Scenario: End time on the start date
- **GIVEN** the property "endTime" is mapped from `end_date` as `date` with `fallback: start_date` and `time: end_time`
- **WHEN** a page with the start date 2027-03-12, no end date and the end time 43200 is published
- **THEN** its data contains `endTime: "2027-03-12T12:00:00+01:00"`

#### Scenario: Own date given
- **WHEN** a page with the start date 2027-03-12, the end date 2027-03-13 and the end time 43200 is published
- **THEN** its data contains `endTime: "2027-03-13T12:00:00+01:00"`

#### Scenario: Neither date given
- **WHEN** a page with neither date is published
- **THEN** its data has no property "endTime"

### Requirement: Options that name fields
The file check SHALL report the options `time` and `fallback` of `date` and the keys of `values` of `flags` when they are not field names, with the location of the property.

#### Scenario: Missing values
- **WHEN** the mapping file maps a property as `flags` without `values`, or with a `field`
- **THEN** the file is reported as invalid, with the location of the property

#### Scenario: Time not a field name
- **WHEN** the mapping file maps a property as `date` with `time: [a, b]`
- **THEN** the file is reported as invalid, with the location of the property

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

### Requirement: Date formatted by a pattern
The converter `date` SHALL accept the option `pattern`, an ICU date pattern. With it, the value SHALL be the date formatted by that pattern in the locale of the record's language and the installation's time zone, instead of ISO 8601. The options `time` and `fallback` SHALL apply as without a pattern. `pattern` and `format` SHALL NOT be used together.

#### Scenario: Short date in German
- **GIVEN** the property "dateShort" is mapped from `start_date` as `date` with `pattern: dd.MM.yy`
- **WHEN** a German page with the start date 2025-10-09 is published
- **THEN** its data contains `dateShort: "09.10.25"`

#### Scenario: Weekday in the record's language
- **GIVEN** the property "day" is mapped from `start_date` as `date` with `pattern: EEEE`
- **WHEN** a page with the start date 2026-10-16 is published in German and in English
- **THEN** the German page's data contains `day: "Freitag"` and the English page's `day: "Friday"`

#### Scenario: Time of day with literal text
- **GIVEN** the property "time" is mapped from `start_date` as `date` with `time: start_time` and `pattern: "HH:mm 'Uhr'"`
- **WHEN** a page with the start date 2027-03-12 and the start time 50400 is published
- **THEN** its data contains `time: "14:00 Uhr"`

#### Scenario: No date
- **WHEN** a page without a start date is published
- **THEN** its data has no property "dateShort"

#### Scenario: Pattern and format together
- **GIVEN** a property mapped as `date` with both `pattern` and `format`
- **WHEN** the mapping is checked
- **THEN** the check reports that `pattern` and `format` exclude each other

### Requirement: Date pattern per language
The option `pattern` SHALL also accept a map from language codes to patterns, with the key `*` for languages that have no own entry. A record whose language has no entry, while the map has no `*` key either, SHALL leave the property out. A map without entries or with a value that is not a text SHALL be reported by the check of the mapping.

#### Scenario: Own pattern for English
- **GIVEN** the property "time" is mapped as `date` with `pattern: { de: "HH:mm 'Uhr'", "*": "h:mm a" }`
- **WHEN** a page with the time 14:00 is published in German and in English
- **THEN** the German page's data contains `time: "14:00 Uhr"` and the English page's `time: "2:00 PM"`

#### Scenario: Language without a pattern
- **GIVEN** the property "time" is mapped with `pattern: { de: "HH:mm 'Uhr'" }`
- **WHEN** the English page is published
- **THEN** its data has no property "time"

### Requirement: Language of a record for formatting
Values formatted in the record's language SHALL use the locale of the site language the record belongs to. A record of all languages (-1), or of a table without a language field, SHALL use the site's default language. Data mapped against a file reference SHALL use the language of the reference.

#### Scenario: Record of all languages
- **GIVEN** a property mapped as `date` with `pattern: EEEE` on a record with the language -1 of a German default site
- **WHEN** the record is published
- **THEN** the weekday is in German

### Requirement: File size in the record's language
The converter `fileSize` SHALL turn a number of bytes into text: the number in the largest unit of base 1024 that keeps it at 1 or more, rounded to two decimals (bytes without decimals), a space and the unit, from `B, KB, MB, GB, TB, PB`. The separators SHALL follow the locale of the record's language. Values that are not a whole number of zero or more SHALL leave the property out.

#### Scenario: Size in German
- **GIVEN** the property "size" of a file is mapped from the field `size` as `fileSize`
- **WHEN** a German element with a file of 526,797 bytes is published
- **THEN** the file's data contains `size: "514,45 KB"`

#### Scenario: Size in English
- **WHEN** the English element with the same file is published
- **THEN** the file's data contains `size: "514.45 KB"`

#### Scenario: Small file
- **WHEN** an element with a file of 800 bytes is published in English
- **THEN** the file's data contains `size: "800 B"`

#### Scenario: Raw and formatted size side by side
- **GIVEN** the file's data maps `bytes` from `size` as `integer` and `size` from `size` as `fileSize`
- **WHEN** an English element with a file of 526,797 bytes is published
- **THEN** the file's data contains `bytes: 526797` and `size: "514.45 KB"`

### Requirement: Options of the file size
The converter `fileSize` SHALL accept the options `decimals` (a whole number of zero or more), `decimalSeparator` and `thousandsSeparator` (texts), and `units` (a list of six texts that replace `B` to `PB`). Given options SHALL override the defaults. The check of the mapping SHALL report option values of the wrong kind.

#### Scenario: Separators fixed by the mapping
- **GIVEN** the property "size" is mapped as `fileSize` with `decimalSeparator: "."`
- **WHEN** a German element with a file of 526,797 bytes is published
- **THEN** the file's data contains `size: "514.45 KB"`

#### Scenario: No decimals and own units
- **GIVEN** the property "size" is mapped as `fileSize` with `decimals: 0` and `units: [Byte, KiB, MiB, GiB, TiB, PiB]`
- **WHEN** an English element with a file of 2,831,155 bytes is published
- **THEN** the file's data contains `size: "3 MiB"`

#### Scenario: Wrong option value
- **GIVEN** a property mapped as `fileSize` with `units: [B, KB]`
- **WHEN** the mapping is checked
- **THEN** the check reports that `units` is a list of six texts

### Requirement: Entries for single pages
The mapping file SHALL accept entries in `pages.single`, under names of the installation, in the form of an entry of `pages.types`. Each SHALL name one page by exactly one of `setting`, a site setting holding a page id, and `page`, a page id. The entry SHALL apply to that page and its translations, before the entry of the page's type and `pages.default`.

#### Scenario: Page named by a site setting
- **GIVEN** the site settings hold `search.pageId: 14`, and `pages.single.search` names the page by `setting: search.pageId` with the type "search-results"
- **WHEN** page 14 is published
- **THEN** the document has the type "search-results" and the data and slots of that entry

#### Scenario: Translation of the named page
- **GIVEN** the same mapping, and page 154 is the English translation of page 14
- **WHEN** page 154 is published
- **THEN** the document has the type "search-results"

#### Scenario: Other pages of the same page type
- **WHEN** a standard page other than page 14 is published
- **THEN** it gets the entry of its page type or the default, as before

#### Scenario: Both or neither of setting and page
- **WHEN** an entry of `pages.single` gives both `setting` and `page`, or neither
- **THEN** the mapping file is invalid and the problem names the entry

### Requirement: Single pages that are not found
An entry of `pages.single` whose setting is not set, does not hold a page id, or names no page of the site SHALL apply to no page; the mapping file SHALL stay valid. If two entries name the same page, the first in the file SHALL apply. The console check SHALL report both cases with the entry's name, without a non-zero exit code for them. The check against a target's types SHALL include the page types, slots and items of all entries of `pages.single`.

#### Scenario: Setting not set
- **GIVEN** `pages.single.search` names its page by `setting: search.pageId`, and the site has no such setting
- **WHEN** a page is published
- **THEN** it gets the entry of its page type or the default, and the console check reports that the entry "search" names no page

#### Scenario: Two entries for the same page
- **GIVEN** `pages.single.search` and `pages.single.results` both name page 14
- **WHEN** page 14 is published
- **THEN** it gets the entry "search", and the console check reports that "results" names the same page as "search"

#### Scenario: Type of a single page missing on the target
- **WHEN** the console check runs against a target that does not define "search-results"
- **THEN** it reports the missing page type with the location `pages.single.search` and ends with a non-zero exit code

### Requirement: Names that are whole numbers
The names of data properties, slots and menu lists in the mapping file SHALL NOT be whole numbers, at any level, as they become keys of JSON objects. A mapping file with such a name SHALL be invalid, with a problem at the location of the name. Names that contain another character SHALL stay valid.

#### Scenario: Slot named by a number
- **WHEN** the default page entry has a slot named `0`
- **THEN** the mapping file is invalid, the problem is at `pages.default.slots.0`, and nothing is sent

#### Scenario: Name with a leading zero
- **WHEN** a content type has a data property named `07`
- **THEN** the name is accepted

### Requirement: Folders and spacers give the page above
When a related page is a folder or a spacer, `id`, `ids` and converters built on them SHALL give the id of the nearest page above it that is not a folder or spacer, the parent of its subpages on the target. A hidden folder or spacer SHALL count as one that is not hidden. Without such a page in the site there SHALL be no id.

#### Scenario: Starting point in a folder
- **GIVEN** the page "Overview" holds a hidden folder "Archive" with a spacer "2026"
- **WHEN** a property maps the uids of the spacer and the folder as `ids` with `table: pages`
- **THEN** it holds the id of "Overview" once

#### Scenario: Folder below the root page
- **WHEN** a folder directly below the site's root page is mapped as `id` with `table: pages`
- **THEN** the value is the id of the root page

### Requirement: Labels in the record's language
The built-in converter `label` SHALL give a label of a language file in the site language of the record. With `key`, an `LLL:` reference with `%s`, it SHALL give the label whose key holds the field's value. With `default`, an `LLL:` reference, an empty field SHALL give that label. Without `key`, a filled field SHALL give its own text. A missing label SHALL be no value. A mapping without `key` and `default` SHALL be invalid.

#### Scenario: Label by the field's value
- **GIVEN** a property `{ field: kind, as: label, key: 'LLL:EXT:site/locallang.xlf:kind.%s' }` and the German label "Vortrag" for `kind.talk`
- **WHEN** a German record with `kind` "talk" is mapped
- **THEN** the value is "Vortrag"

#### Scenario: Default label for an empty field
- **GIVEN** a property `{ field: link_label, as: label, default: 'LLL:EXT:site/locallang.xlf:more' }`
- **WHEN** a record with an empty `link_label` is mapped
- **THEN** the value is the label `more` in the record's language

### Requirement: First field with text
The built-in converter `firstText` SHALL give the text of the first field in its option `fields`, a list of at least two field names, that is not empty. It reads no field of its own. When all are empty, there SHALL be no value.

#### Scenario: Navigation title, else title
- **GIVEN** a property `{ as: firstText, fields: [nav_title, title] }`
- **WHEN** a page with an empty navigation title and the title "Team" is mapped
- **THEN** the value is "Team"

### Requirement: Anchor of a content element
The built-in converter `contentAnchor` SHALL give `c` and the uid of a content element in the default language, so that a translation has the anchor of its default element. It reads no field and has no options. For records of other tables there SHALL be no value.

#### Scenario: Translated element
- **WHEN** the translation 812 of the content element 640 is mapped with `{ as: contentAnchor }`
- **THEN** the value is "c640"

### Requirement: Parts of a link field
The converter `link` SHALL have the option `part`: `url`, the default, gives the address as before; `target` gives the target of the link; `email` gives the address of an email link without `mailto:` and parameters; `mailto` gives that address as a `mailto:` link. A link without a target, or that is not an email link for `email` and `mailto`, SHALL be no value.

#### Scenario: Target
- **WHEN** a field holding `t3://page?uid=5 _blank` is mapped with `{ as: link, part: target }`
- **THEN** the value is "_blank"

#### Scenario: Email address
- **WHEN** a field holding `mailto:info@example.org?subject=Hello` is mapped with `part: email` and with `part: mailto`
- **THEN** the values are "info@example.org" and "mailto:info@example.org"

### Requirement: One list of several lists
The built-in converter `joinedList` SHALL give one list of the lists that the properties in its option `data`, at least two, give, in their order. A property that gives no list SHALL add nothing. An empty result SHALL be no value.

#### Scenario: Title image and further images
- **GIVEN** a property `joinedList` with `data` "title" from the field `image` and "more" from the field `assets`, both as `images`
- **WHEN** a page with one title image and two further images is mapped
- **THEN** the value is a list of three images, the title image first

### Requirement: Section menu
The built-in converter `sectionMenu` SHALL give, for a content element, a list of `{url, label}` for the elements of its page that are shown in section menus and are not section menus, in their order, with `url` the anchor `#c<uid>` of the default element. The label SHALL be the first filled field of `titleFields`, default `header`. Elements whose field `excludeField` is not 0 SHALL be left out. A translation SHALL list the elements that have a translation in its language.

#### Scenario: Elements of the page
- **GIVEN** a page with the elements 10 "Intro" and 11 "Team" shown in section menus and 12 not shown
- **WHEN** a section menu element on that page is mapped with `{ as: sectionMenu }`
- **THEN** the value is `[{url: "#c10", label: "Intro"}, {url: "#c11", label: "Team"}]`

#### Scenario: Elements inside a container
- **GIVEN** the element 11 has the value 30 in the field `container_parent`
- **WHEN** the section menu is mapped with `excludeField: container_parent`
- **THEN** the element 11 is not listed

### Requirement: Address of a page
The built-in converter `pagePath` SHALL give the address on the Fortlet site, in the language of the record, of the mapped page or the page the record is on; with `page: siteRoot` of the site's root page; with `setting` of the page whose uid the named site setting holds. It reads no field. A setting that is not set or names no page SHALL be no value. TypoScript constants SHALL NOT be read.

#### Scenario: Page named by a site setting
- **GIVEN** the site settings hold `search.pageId: 14` and page 14 has the path "/search"
- **WHEN** a record is mapped with `{ as: pagePath, setting: search.pageId }`
- **THEN** the value is the address of "/search"

#### Scenario: Root page in the record's language
- **WHEN** an English element is mapped with `{ as: pagePath, page: siteRoot }`
- **THEN** the value is the address of the English root page

### Requirement: Id of a record named by a site setting
The built-in converter `siteSettingId` SHALL give the Fortlet id of the record of the table `table` whose uid the site setting `setting` holds, for every record of the site. A setting that holds a list SHALL give its first entry. A setting that is not set, or a record that would not be published, SHALL be no value. It reads no field.

#### Scenario: Folder of events
- **GIVEN** the site settings hold `events.storagePages: 3`
- **WHEN** an element is mapped with `{ as: siteSettingId, setting: events.storagePages, table: pages }`
- **THEN** the value is the Fortlet id of page 3

### Requirement: Text as HTML
The built-in converter `htmlText` SHALL give a field's text with special characters escaped and entities kept, for templates that print a value unescaped. With the option `softHyphen`, every occurrence of that marker SHALL become a soft hyphen. An empty field SHALL be no value.

#### Scenario: Escaped header with soft hyphen
- **WHEN** a header `Energie--wende & mehr` is mapped with `{ as: htmlText, softHyphen: '--' }`
- **THEN** the value is `Energie&shy;wende &amp; mehr`

### Requirement: Converters of the installation with a built-in name
A converter the installation registers with the name of a built-in converter SHALL replace the built-in one for every mapping of that installation.

#### Scenario: Own converter named label
- **GIVEN** the installation registers its own converter "label"
- **WHEN** a mapping uses `as: label`
- **THEN** the value is computed by the installation's converter
