## ADDED Requirements

### Requirement: Values from site settings
The built-in converter `siteSetting` SHALL compute the value of the site setting named by its option `setting`, by a dotted path, for the site's root page. For every other page it SHALL compute no value, so that a value configured from a site setting is carried only by the root page. It reads no field. A missing setting SHALL be no value.

#### Scenario: Setting on the root page
- **GIVEN** the site settings hold `footer.folder: 6` and the mapping uses `{ as: siteSetting, setting: footer.folder }`
- **WHEN** the site's root page is mapped
- **THEN** the value is 6

#### Scenario: Other pages
- **WHEN** a page below the root is mapped with the same property
- **THEN** the property has no value
