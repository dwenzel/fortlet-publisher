## ADDED Requirements

### Requirement: Pages outside their time window
A page SHALL be publishable only within its start and end time. Before its start time or after its end time the mapping SHALL report that the page is not publishable, naming the start or end time, and nothing SHALL be sent.

#### Scenario: Page before its start time
- **WHEN** a page that starts on 1 March, 08:00 is mapped before that time
- **THEN** the mapping reports that the page starts on 1 March, 08:00, and no document is produced

#### Scenario: Page after its end time
- **WHEN** a page that ended on 3 November is mapped after that time
- **THEN** the mapping reports that the page ended on 3 November, and no document is produced

#### Scenario: Page within its time window
- **WHEN** a page that started on 1 March and ends on 31 May is mapped on 15 April
- **THEN** a page document is produced

## MODIFIED Requirements

### Requirement: Pages above a page
A page SHALL be publishable only if no page between it and the site's root page is hidden, outside its start and end time, or of a type that is not published. Folders and spacers SHALL be skipped in this check, whether hidden or not. Otherwise the mapping SHALL report that the page is not publishable, naming the page above it that is in the way, and nothing SHALL be sent.

#### Scenario: Page below a hidden folder
- **GIVEN** the visible page "Event" below the hidden folder "Landing pages"
- **WHEN** "Event" is mapped
- **THEN** a page document is produced

#### Scenario: Page below a hidden page
- **GIVEN** the visible page "Archive 2020" below the hidden page "Archive"
- **WHEN** "Archive 2020" is mapped
- **THEN** the mapping reports that the page is below the hidden page "Archive", and nothing is sent

#### Scenario: Page below an ended page
- **GIVEN** the page "Conditions" below the page "Offer", which ended on 31 May
- **WHEN** "Conditions" is mapped after that time
- **THEN** the mapping reports that the page is below "Offer", which ended on 31 May, and nothing is sent

#### Scenario: Page below a shortcut
- **GIVEN** the page "Job offer" below the shortcut "Careers"
- **WHEN** "Job offer" is mapped
- **THEN** the mapping reports that the page is below "Careers", whose page type is not published, and nothing is sent
