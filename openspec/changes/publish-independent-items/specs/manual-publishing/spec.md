## MODIFIED Requirements

### Requirement: Publish or remove one page
Choosing a publish entry SHALL map the page and publish it to the chosen target, together with the independent items it refers to that are missing or changed on that target (see independent-items), in one request; choosing a remove entry SHALL remove the page from that target. Only this page and the items it refers to SHALL be affected, not its subpages or other content. Removing a page SHALL NOT remove the items it refers to. The outcome SHALL be recorded as the publication status defines.

#### Scenario: Publish a page
- **WHEN** the editor chooses "Publish to Preview" for a page whose parent is on "Preview"
- **THEN** the page is on "Preview" afterwards and its publication is recorded for "Preview" only

#### Scenario: Publish a page that refers to an item
- **GIVEN** the page "Team" refers to the contact "Ada", which is not on "Preview"
- **WHEN** the editor chooses "Publish to Preview" for "Team"
- **THEN** "Ada" and "Team" are on "Preview" afterwards and both publications are recorded

#### Scenario: Remove a page
- **WHEN** the editor chooses "Remove from Preview" for a published page without published subpages
- **THEN** the page is no longer on "Preview" and its record for "Preview" is gone
