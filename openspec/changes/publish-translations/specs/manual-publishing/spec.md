## MODIFIED Requirements

### Requirement: Views without publishing buttons
The Publish and Unpublish buttons SHALL appear only for exactly one stored page, in the default language or a translation in a language of the page's site. A page that is not publishable, a page of a site without usable targets, and an editor without permission for any target SHALL get no Publish button. A translation SHALL get entries only for targets that publish its language.

#### Scenario: Several records in one form
- **WHEN** the editor edits two pages at once, or a content element
- **THEN** no Publish or Unpublish button is shown

#### Scenario: Folder in the list module
- **WHEN** the editor selects a folder of a site with targets in the list module
- **THEN** no Publish button is shown

#### Scenario: Editor without permission
- **WHEN** an editor without permission for any target opens the edit form of a page
- **THEN** neither button is shown

#### Scenario: Translation and the languages of targets
- **GIVEN** only the target "Preview" publishes English
- **WHEN** the editor opens the edit form of an English page translation
- **THEN** the Publish button has the entry "Preview" only
