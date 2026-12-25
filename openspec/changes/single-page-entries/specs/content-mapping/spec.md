## ADDED Requirements

### Requirement: Entries for single pages
The mapping file SHALL accept entries in `pages.single`, under names of the installation, in the form of an entry of `pages.types`. Each SHALL name one page by exactly one of `setting`, a site setting holding a page id, and `page`, a page id. The entry SHALL apply to that page and its translations, before the entry of the page's type and `pages.default`.

#### Scenario: Page named by a site setting
- **GIVEN** the site settings hold `search.pageId: 14`, and `pages.single.search` names the page by `setting: search.pageId` with the type "search-results"
- **WHEN** page 14 is published
- **THEN** the document has the type "search-results" and the data and slots of that entry

#### Scenario: Translation of the named page
- **GIVEN** the same mapping, and page 154 is the English translation of page 14
- **WHEN** page 154 is published
- **THEN** the document has the type "search-results"

#### Scenario: Other pages of the same page type
- **WHEN** a standard page other than page 14 is published
- **THEN** it gets the entry of its page type or the default, as before

#### Scenario: Both or neither of setting and page
- **WHEN** an entry of `pages.single` gives both `setting` and `page`, or neither
- **THEN** the mapping file is invalid and the problem names the entry

### Requirement: Single pages that are not found
An entry of `pages.single` whose setting is not set, does not hold a page id, or names no page of the site SHALL apply to no page; the mapping file SHALL stay valid. If two entries name the same page, the first in the file SHALL apply. The console check SHALL report both cases with the entry's name, without a non-zero exit code for them. The check against a target's types SHALL include the page types, slots and items of all entries of `pages.single`.

#### Scenario: Setting not set
- **GIVEN** `pages.single.search` names its page by `setting: search.pageId`, and the site has no such setting
- **WHEN** a page is published
- **THEN** it gets the entry of its page type or the default, and the console check reports that the entry "search" names no page

#### Scenario: Two entries for the same page
- **GIVEN** `pages.single.search` and `pages.single.results` both name page 14
- **WHEN** page 14 is published
- **THEN** it gets the entry "search", and the console check reports that "results" names the same page as "search"

#### Scenario: Type of a single page missing on the target
- **WHEN** the console check runs against a target that does not define "search-results"
- **THEN** it reports the missing page type with the location `pages.single.search` and ends with a non-zero exit code
