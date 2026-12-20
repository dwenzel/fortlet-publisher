# Spec Delta

## MODIFIED Requirements

### Requirement: Structure only until content is mapped
The built-in mapping SHALL send no content and no page type for pages of a site without a mapping file: the target uses its default page type and the page has no slots or data. For pages of a site with a mapping file, the document SHALL additionally carry the type, data and slots defined by the content mapping. A mapping supplied by the installation SHALL be able to replace the built-in one without changes to publishing or status.

#### Scenario: Built-in mapping
- **WHEN** a page with content elements of a site without a mapping file is mapped
- **THEN** the document contains no type, no data and no slots

#### Scenario: Site with a mapping file
- **WHEN** a page of a site with a mapping file is mapped
- **THEN** the document contains the page structure as before, and the type, data and slots from the content mapping

#### Scenario: Replaced mapping
- **GIVEN** the installation provides its own page mapping
- **WHEN** a page is published from the page tree
- **THEN** the document of that mapping is sent, and the status is derived from it
