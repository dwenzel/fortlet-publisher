## MODIFIED Requirements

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
