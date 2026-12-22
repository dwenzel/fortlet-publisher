## MODIFIED Requirements

### Requirement: Base address for files per target
A target entry SHALL choose how it receives files under the key `files`: `external` (the default) or `upload`. With `external`, every file address SHALL be absolute: the key `fileBaseUrl` SHALL complete every address the storage does not give as absolute; without it, the scheme and host of the site's base URL SHALL be used. With `upload`, files SHALL be uploaded and named by their managed address, and `fileBaseUrl` SHALL NOT be used.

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

## ADDED Requirements

### Requirement: File settings are validated
A `fileBaseUrl` that is not an absolute http or https address, a value of `files` other than `external` and `upload`, and a target with external files whose site base has no host and that sets no `fileBaseUrl`, SHALL make the target unusable, with the reason reported with the site and the identifier.

#### Scenario: No absolute address possible
- **GIVEN** the site's base is `/` and the target `preview` sets neither `files` nor `fileBaseUrl`
- **THEN** the target is not usable, and the error says that its file addresses cannot be absolute

#### Scenario: Uploading target
- **GIVEN** the site's base is `/` and the target `preview` sets `files: upload`
- **THEN** the target is usable, and its files are uploaded

#### Scenario: Unknown way of receiving files
- **WHEN** the target `preview` sets `files: copy`
- **THEN** the target is not usable, and the error names `files` and the allowed values
