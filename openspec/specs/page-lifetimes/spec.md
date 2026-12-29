# page-lifetimes Specification

## Purpose

Which lifetime for browser caches (`cache: { maxAge }`) a page is sent with: from the page's own cache lifetime, else from its entry in the mapping file, else none, so the target's default applies.

## Requirements

### Requirement: Lifetime from the mapping file
An entry of `pages.default`, `pages.types` or `pages.single` in the mapping file MAY set `cache: { maxAge: <0..31536000> }`. A page SHALL be sent with the `cache` of its own entry, else with that of `pages.default`, if any.

#### Scenario: Lifetime of a page type
- **GIVEN** the entry of the page type `article` sets `cache: { maxAge: 3600 }`
- **WHEN** an article page is published
- **THEN** its document carries `cache: { maxAge: 3600 }`

#### Scenario: Single page that must change at once
- **GIVEN** `pages.default` sets `cache: { maxAge: 86400 }` and the single page `newsOverview` sets `cache: { maxAge: 0 }`
- **WHEN** the news overview and another page are published
- **THEN** the news overview carries `maxAge: 0` and the other page `maxAge: 86400`

### Requirement: Lifetimes are validated
`fortlet:mapping:check` SHALL report a `cache` that is not an object, an unknown key in it, and a `maxAge` that is missing, not a whole number or outside 0 to 31536000, with its location.

#### Scenario: Invalid lifetime
- **WHEN** an entry sets `cache: { maxAge: 40000000 }`
- **THEN** the mapping check reports the value outside 0 to 31536000 with the entry's location

### Requirement: Lifetime of the page record
A page whose TYPO3 cache lifetime (`cache_timeout`) is greater than 0 SHALL be sent with that value as `cache.maxAge`, capped at 31536000, instead of the value from the mapping file. A translated page SHALL use its own `cache_timeout` when set, else that of its default page.

#### Scenario: Editor sets a lifetime
- **GIVEN** the page type entry sets `maxAge: 86400` and the page's cache lifetime is 1 hour
- **WHEN** the page is published
- **THEN** its document carries `cache: { maxAge: 3600 }`

### Requirement: No lifetime by default
A page without a lifetime from its page record or the mapping file SHALL be sent without `cache`, so the target's default applies.

#### Scenario: Nothing configured
- **GIVEN** no mapping entry sets `cache` and the page has no cache lifetime
- **WHEN** the page is published
- **THEN** its document has no `cache` property

### Requirement: Lifetime of redirect pages
A shortcut sent as a redirect page SHALL carry `cache` only when its page record has a cache lifetime; the mapping file does not apply to it.

#### Scenario: Shortcut with a lifetime
- **GIVEN** a shortcut with a cache lifetime of 1 day
- **WHEN** it is published
- **THEN** its redirect document carries `cache: { maxAge: 86400 }`

### Requirement: A changed lifetime needs a new publication
A changed lifetime in the mapping file or the page record SHALL reach a target with the next publication of the page. A change of the mapping file SHALL NOT mark pages as edited; a change of `cache_timeout` marks the page as edited like any change of the page record.

#### Scenario: Lifetime added to a type
- **GIVEN** article pages are published without `cache`
- **WHEN** the type entry gets `cache: { maxAge: 3600 }`
- **THEN** the article pages on the target keep no lifetime until they are published again
