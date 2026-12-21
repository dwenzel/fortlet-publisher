## MODIFIED Requirements

### Requirement: Pages are mapped when they are sent
Each queued page SHALL be mapped when it is sent, not when it was enqueued. A publication entry whose page and referred items are unchanged since their last successful publication on that target SHALL count as sent without a request; if only referred items changed, only they SHALL be sent. A page that is no longer publishable when it is sent SHALL be recorded as a failure of that entry with the reason. A page whose own start time lies ahead SHALL wait for it, as when published by hand.

#### Scenario: Unchanged page
- **GIVEN** a job entry for "Offer", which is published on "Preview" and was not edited since
- **WHEN** the command runs
- **THEN** nothing is sent for "Offer" and its entry counts as sent

#### Scenario: Unchanged page with a changed item
- **GIVEN** a job entry for "Team", which is unchanged on "Preview", and its contact "Ada" was edited since her publication
- **WHEN** the command runs
- **THEN** only "Ada" is sent, and the entry of "Team" counts as sent

#### Scenario: Hidden before sending
- **GIVEN** a job entry for "Offer" and "Offer" was hidden after the job was enqueued
- **WHEN** the command runs
- **THEN** nothing is sent for "Offer" and its entry failed with the reason that hidden pages are not published
