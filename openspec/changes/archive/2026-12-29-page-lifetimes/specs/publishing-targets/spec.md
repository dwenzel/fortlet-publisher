## ADDED Requirements

### Requirement: Lifetimes per target
A target entry MAY set `pageLifetimes: false`. Pages and redirect pages SHALL then be sent to that target without `cache`, whatever the mapping file and the page records say. Without the key, or with `true`, lifetimes SHALL be sent. Another value SHALL make the target unusable, with the site, the identifier and the key reported.

#### Scenario: Preview always current
- **GIVEN** the target `preview` sets `pageLifetimes: false` and the page type entry sets `cache: { maxAge: 3600 }`
- **WHEN** a page of that type is published to `preview` and to `production`
- **THEN** the document for `preview` has no `cache`, and the one for `production` carries `maxAge: 3600`

#### Scenario: Invalid value
- **WHEN** the target `preview` sets `pageLifetimes: sometimes`
- **THEN** the target is not usable, and the error names `pageLifetimes`
