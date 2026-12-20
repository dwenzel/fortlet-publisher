# page-navigation Specification

## Purpose

Defines the navigation a published page carries for the menus of a Fortlet site: its menu title, whether it is hidden from menus, its position among its siblings and whether it starts a section; how the mapping file configures these values, how they are checked, and how pages in folders stay out of menus.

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
