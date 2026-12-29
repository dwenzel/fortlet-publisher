## MODIFIED Requirements

### Requirement: Pages that are never published
Folders, spacers, link pages and other page types that are never published SHALL be shown in the tree as dimmed structure rows, so that the pages below them keep their place in the tree. A structure row SHALL show no state, SHALL offer no action, and SHALL NOT be counted or be part of any action. A structure row SHALL be shown only when a page shown below it is listed.

#### Scenario: Folder in the subtree
- **GIVEN** a folder below "Services" with 3 pages in it
- **WHEN** the module shows "Services" with all levels
- **THEN** the folder is shown dimmed without states, the 3 pages below it are shown with their states, and the counts include the 3 pages but not the folder

#### Scenario: Empty folder
- **GIVEN** a folder below "Services" with nothing in it that could be published
- **WHEN** the module shows "Services" with all levels
- **THEN** the folder is not shown

## ADDED Requirements

### Requirement: Shortcuts in the module
Shortcut pages SHALL be shown as pages, with their state and actions, and SHALL be counted and be part of actions like other pages.

#### Scenario: Shortcut in the subtree
- **GIVEN** the shortcut "Careers" below "Services" with 2 pages below it, none of them on the target
- **WHEN** the module shows "Services" with all levels
- **THEN** "Careers" is shown as not published with its actions, and the counts include "Careers" and the 2 pages
