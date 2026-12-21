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
The value of a data property SHALL be computed by a named converter from one or more fields of the record. The extension SHALL provide converters for text, integers, numbers, booleans, dates, lists of lines, rich text, links, values of a FlexForm field by path, related records mapped to a list of objects, and fixed values. An installation SHALL be able to register its own converters by name.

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
The extension SHALL provide the converter `map`, which returns the entry of its option `values` for the field's value, otherwise its option `default`; without a matching entry and without `default`, the property SHALL be left out. An entry or the default MAY be a list of plain values; an empty list SHALL leave the property out.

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
