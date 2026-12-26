## ADDED Requirements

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
