## MODIFIED Requirements

### Requirement: State per page and target
Each row SHALL show, for each usable target of the site the user may publish to, the page's state on that target as the page tree status derives it, including queued and waiting for the start time. Each state SHALL be an icon with the state's text as its title and as text for assistive technology; a failed state's text SHALL name the reason of the last attempt. Showing the list SHALL NOT send requests to targets and SHALL NOT map pages.

#### Scenario: Edited page
- **GIVEN** a page published on Production yesterday and saved today
- **WHEN** the module lists it
- **THEN** its row shows "edited since publication" for Production, with yesterday's time of publication

#### Scenario: Failed page
- **GIVEN** a page whose last attempt on Preview was rejected by the target
- **WHEN** the module lists it
- **THEN** its row shows "failed" for Preview with the kind and message of the failure

### Requirement: Page icons
Each row SHALL show the backend's icon for the page record, with the overlays the backend shows in its page tree, and the backend's descriptive text for the record as the icon's title and accessible label. A translation SHALL show the icon of the translated record. When the user may edit the page, the icon SHALL open the backend's context menu for it, as in the page tree overview. The title SHALL be plain text.

#### Scenario: Hidden page with an end time
- **GIVEN** a hidden page with an end time below "Services"
- **WHEN** the module shows it
- **THEN** its row shows the page icon with the hidden overlay, and the icon's title and accessible label say that it is hidden and name the end time

#### Scenario: Context menu
- **WHEN** an editor who may edit "Offer" clicks its icon
- **THEN** the backend's context menu for "Offer" opens, and the title "Offer" is not a link

### Requirement: Buttons of the page actions
The actions per page SHALL be a group of icon-only buttons in the last column, as the backend's record list shows its actions, each with its text as title and as accessible label. The column SHALL have no visible heading.

#### Scenario: Button text
- **WHEN** the editor points at the publish button of a row for Production
- **THEN** it shows the text "Publish to Production", which is also its accessible label

## ADDED Requirements

### Requirement: Time of publication
For each target, the module SHALL show the time of the page's last successful publication there in its own column, in the backend's date and time format, and SHALL leave it empty when the page is not on the target.

#### Scenario: Published page
- **GIVEN** "Offer" was published on Production on 27 December 2026 at 10:30
- **WHEN** the module lists it
- **THEN** the "Published" column for Production shows that date and time, and the state column shows only the state

### Requirement: Pages that cannot be published
When a page offers "Publish" but cannot be published (for example, because it is hidden or its end time has passed), the publish button SHALL be shown deactivated, with the reason as its title and accessible label, and SHALL do nothing. "Unpublish" SHALL stay available when the page is on the target.

#### Scenario: Hidden page that is still on the target
- **GIVEN** "Archive" is hidden, published on Preview, and edited since
- **WHEN** the module lists it for Preview
- **THEN** its publish button is deactivated with the text "Hidden pages are not published.", and its unpublish button is available
