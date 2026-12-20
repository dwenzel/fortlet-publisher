## ADDED Requirements

### Requirement: Base address for files per site
A site SHALL be able to set the absolute base address of its files under the key `fortletFileBaseUrl` next to `fortletTargets`. It SHALL complete every file address the storage does not give as absolute, for all targets of the site. Without it, the scheme and host of the site's base URL SHALL be used. A value that is not an absolute http or https address SHALL make the site's targets unusable, with the reason reported with the site.

#### Scenario: Files served by the CMS host
- **GIVEN** the site's base URL is `https://www.example.org/` and it sets `fortletFileBaseUrl: https://cms.example.org`
- **WHEN** a page with an image is mapped
- **THEN** the image's addresses start with `https://cms.example.org/`

#### Scenario: Without a base address for files
- **GIVEN** the site's base URL is `https://www.example.org/` and it sets no `fortletFileBaseUrl`
- **WHEN** a page with an image is mapped
- **THEN** the image's addresses start with `https://www.example.org/`

#### Scenario: Invalid base address
- **WHEN** a site sets `fortletFileBaseUrl: cms.example.org`
- **THEN** none of its targets is usable, and the error names the site and the invalid base address for files
