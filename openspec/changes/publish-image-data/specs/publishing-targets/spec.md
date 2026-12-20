## ADDED Requirements

### Requirement: Base address for files per target
A target entry SHALL be able to set the absolute base address of files under the key `fileBaseUrl`. It SHALL complete every file address the storage does not give as absolute, in the data sent to that target. Without it, the scheme and host of the site's base URL SHALL be used. A value that is not an absolute http or https address SHALL make the target unusable, with the reason reported with the site and the identifier.

#### Scenario: Different file hosts per target
- **GIVEN** the target `preview` sets `fileBaseUrl: https://cms.example.org` and the target `production` sets `fileBaseUrl: https://files.example.org`
- **WHEN** a page with an image is published to both
- **THEN** the image's addresses sent to `preview` start with `https://cms.example.org/`, and those sent to `production` with `https://files.example.org/`

#### Scenario: Without a base address for files
- **GIVEN** the site's base URL is `https://www.example.org/` and the target sets no `fileBaseUrl`
- **WHEN** a page with an image is published to it
- **THEN** the image's addresses start with `https://www.example.org/`

#### Scenario: Invalid base address
- **WHEN** the target `preview` sets `fileBaseUrl: cms.example.org`
- **THEN** the target is not usable, and the error names the site, the identifier and the invalid base address for files
