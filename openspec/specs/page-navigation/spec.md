# page-navigation Specification

## Purpose

Defines the navigation a published page carries for the menus of a Fortlet site: its menu title, whether it is hidden from menus, its position among its siblings, whether it starts a section, and the menu lists it carries for composed menus; how the mapping file configures these values and lists, how they are checked, and how pages in folders stay out of menus.

## Requirements

### Requirement: Navigation from the mapping file
The mapping file MAY configure `pages.navigation` with the properties `title`, `hidden`, `position` and `section`, each mapped like a data property: from a field by a converter, or by a converter that reads no field. The page document SHALL carry `navigation` with the configured properties whose value is not empty. Without `pages.navigation` the document SHALL carry no navigation. Other property names under `pages.navigation` SHALL make the mapping file invalid.

#### Scenario: Menu title, hiding and order
- **GIVEN** the mapping configures `title` from the page's navigation title, `hidden` from its hide-in-menu flag as a boolean, and `position` from its sorting as an integer
- **WHEN** the page "Good practice examples" with the navigation title "Good practice", not hidden, with sorting 512 is published
- **THEN** the document has `navigation` with the title "Good practice", `hidden` false and the position 512

#### Scenario: Empty menu title
- **GIVEN** the mapping configures `title` from the page's navigation title
- **WHEN** a page without a navigation title is published
- **THEN** its navigation has no title, and the target falls back to the page's own title

#### Scenario: No navigation configured
- **WHEN** a page is published with a mapping file without `pages.navigation`
- **THEN** the document has no `navigation`

#### Scenario: Unknown navigation property
- **WHEN** the mapping file configures `pages.navigation.order`
- **THEN** the mapping file is reported as invalid at `pages.navigation.order`, naming the known properties

### Requirement: Navigation values are checked
Before a page is sent, `title` SHALL be a string, `hidden` and `section` booleans, and `position` an integer. A value of another kind SHALL make the page not publishable, and the message SHALL name the property and the kind of value it got. Nothing SHALL be sent then.

#### Scenario: Position that is not a number
- **GIVEN** `position` is mapped from a field as text
- **WHEN** a page whose field holds "first" is published
- **THEN** publishing is refused with a message naming `navigation.position` and that it got text, and nothing is sent

### Requirement: Pages lifted out of folders stay out of menus
When `pages.navigation` is configured and a page's parent on the target is not its parent in TYPO3, because one or more folders or spacers lie between them, the page SHALL be sent with `hidden` true, whatever the mapping computes for `hidden`.

#### Scenario: Page in a folder
- **GIVEN** the page "Event" lies in the folder "Landing pages" directly below the root page, and the mapping configures `hidden` from the hide-in-menu flag
- **WHEN** "Event", not hidden in TYPO3's menus, is published
- **THEN** its parent is the root page and its navigation has `hidden` true

#### Scenario: Page directly below its parent
- **WHEN** the page "Team" directly below "About" is published
- **THEN** its navigation has `hidden` as the mapping computes it

### Requirement: Sections from an installation's converter
An installation SHALL be able to mark the start of a section by registering a converter and using it for `section`. The extension SHALL NOT decide by itself which pages start a section.

#### Scenario: Section converter
- **GIVEN** the installation registers a converter "subSite" that returns true for pages carrying its own site configuration, and the mapping uses it for `section`
- **WHEN** such a page is published
- **THEN** its navigation has `section` true, and pages for which the converter returns false carry `section` false

### Requirement: Menu lists from the mapping file
The mapping file MAY configure `pages.navigation.menus`, an object of list names and their configuration: a source given by `as` and the options of that source. For each configured name, the source SHALL compute for a page either a list or no list. The page document SHALL carry `navigation.menus` with the lists computed for it, and SHALL carry no list of a name the source computed none for.

#### Scenario: Footer list on the root page
- **GIVEN** the mapping file configures the list `footer` with the source `folder` and a folder property that computes a folder id for the root page only
- **WHEN** the root page is published
- **THEN** its navigation carries `menus.footer` with the entries of that folder

#### Scenario: Page without a list
- **GIVEN** the same configuration
- **WHEN** a page below the root is published
- **THEN** its navigation carries no list `footer`, and the target uses the root's list for it

### Requirement: Menu list configuration is checked
A list name SHALL be non-empty. The keys of an entry's `values` SHALL NOT be `title`, `path`, `active`, `current` or `external`. An unknown source or invalid options of a source SHALL make the mapping file invalid, with the location of the problem.

#### Scenario: Unknown source
- **WHEN** the mapping file configures `menus: { footer: { as: sitemap } }`
- **THEN** the mapping file is reported as invalid at `pages.navigation.menus.footer.as`, naming the available sources

### Requirement: Pages left out of menu lists
A page that is hidden, kept out of menus, outside its publication period at the time of publishing, or restricted to user groups SHALL NOT become an entry, as in TYPO3's menus. A folder, spacer or recycler SHALL NOT become an entry.

#### Scenario: Hidden page
- **WHEN** a page of the folder is hidden
- **THEN** it is not an entry of the list

### Requirement: Entries of a menu list
A shortcut SHALL become a reference to its target page with the shortcut's menu title (its navigation title, else its title), and SHALL be left out when its target cannot be determined. Every other page SHALL become a reference to its Fortlet id without a title, so the target shows the page's own menu title. No TYPO3 identifier SHALL appear in an entry.

#### Scenario: Folder with a shortcut, a link and a page kept out of menus
- **GIVEN** a folder with, in this order, the page "Imprint", the page "Questions" kept out of menus, the shortcut "Press" to the page "Press area" and a link page "Partner" to `https://partner.example.org`
- **WHEN** its list is computed
- **THEN** the entries are a reference to "Imprint", a reference to "Press area" with the title "Press", and a link to `https://partner.example.org` with the title "Partner"

### Requirement: Link pages in menu lists
A link page SHALL become a link with its address and menu title when it points outside the site, and a reference with its menu title when it points to a page of the site. A link page that points to anything else, such as a file or an e-mail address, SHALL NOT become an entry.

#### Scenario: Link to a page of the site
- **WHEN** a link page "Contact" of the folder points to the page "Contact us" of the site
- **THEN** the entry is a reference to "Contact us" with the title "Contact"

### Requirement: Lists of a folder
The source `folder` SHALL compute the entries of the subpages of the page whose id the property `folder` computes, in their order in the page tree. When the property computes no value, the page SHALL carry no list. When the folder yields no entries, the option `whenEmpty` SHALL decide: `empty` (the default) sends an empty list, `inherit` sends no list.

#### Scenario: Own footer of a sub-site
- **GIVEN** the list `footer` from the source `folder` with `whenEmpty: inherit`, and a sub-site whose folder property names a folder with visible pages
- **WHEN** the sub-site's start page is published
- **THEN** it carries its own list `footer`

#### Scenario: Empty folder falls back
- **GIVEN** the same list, and a sub-site whose folder has no visible pages
- **WHEN** the sub-site's start page is published
- **THEN** it carries no list `footer`, and the target uses the list of a page above it

#### Scenario: Empty menu
- **GIVEN** the list `meta` from the source `folder` with `whenEmpty: empty`, and a sub-site whose folder has no visible pages
- **WHEN** the sub-site's start page is published
- **THEN** it carries an empty list `meta`

### Requirement: Lists of named pages
The source `pages` SHALL compute a list from its option `entries`, a list of entries each with a property `page` that computes a page id and optional `values`, an object of further values for the template. Each entry SHALL follow the entry rules; an entry whose page is left out or whose property computes no value SHALL be left out. When no entry's property computes a value, the page SHALL carry no list; when values are computed but all pages are left out, it SHALL carry an empty list.

#### Scenario: Accessibility menu with flags
- **GIVEN** the list `accessibility` with two entries, the page computed from the site setting for sign language with `values: { isSignLanguage: true }` and the page for plain language with `values: { isPlainLanguage: true }`
- **WHEN** the root page is published and both pages are visible
- **THEN** it carries the list with a reference to each page and its values

#### Scenario: One of the pages is hidden
- **WHEN** the page for sign language is hidden
- **THEN** the list holds only the entry for plain language

#### Scenario: Reserved value name
- **WHEN** an entry has `values: { title: "Sign language" }`
- **THEN** the mapping file is reported as invalid at the location of that entry

### Requirement: Menu list sources of the installation
An installation SHALL be able to register a source of menu lists by name that computes a list or no list for a page. The entries it computes SHALL be checked against the entry format before the page is sent.

#### Scenario: Own source
- **GIVEN** the installation registers a source "partners" and the mapping file configures `menus: { partners: { as: partners } }`
- **WHEN** a page is published
- **THEN** its list `partners` holds what that source computed for the page

### Requirement: Lists follow their page
A list SHALL be computed when the page that carries it is published, and SHALL NOT be sent on its own. A change to the pages of a folder or to a setting a list is computed from SHALL reach the target when the page carrying the list is published again.

#### Scenario: Page added to the footer folder
- **GIVEN** the root page carries the list `footer` and an editor adds a page to the footer folder
- **WHEN** the root page is published again
- **THEN** its list `footer` holds the new page
