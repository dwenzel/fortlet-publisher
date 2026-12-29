# publishing-targets Specification

## Purpose

Defines where a TYPO3 site publishes its content: the Fortlet targets configured for each site, how they are validated, and who may publish to each of them.

## Requirements

### Requirement: Targets are configured per site
Each site SHALL declare its Fortlet targets in its site configuration under the key `fortletTargets`, as a list of entries with an identifier, a label, a base URL and an API key. A site without this key has no targets. Targets of one site SHALL NOT be available to another site.

#### Scenario: Site with two targets
- **WHEN** a site configuration contains `fortletTargets` with the entries `preview` and `production`
- **THEN** the extension reports exactly these two targets for that site, in the configured order, each with its label, base URL and API key

#### Scenario: Site without targets
- **WHEN** a site configuration has no `fortletTargets` key
- **THEN** the extension reports no targets for that site and does not fail

#### Scenario: Targets do not leak between sites
- **GIVEN** site A configures the target `preview` and site B configures none
- **WHEN** the targets of site B are requested
- **THEN** no target is reported

### Requirement: Id namespace per site
Each site that configures targets SHALL declare a UUID under the key `fortletIdNamespace` next to `fortletTargets`. It is the namespace from which the Fortlet ids of the site's records are derived. If it is missing or not a valid UUID, none of the site's targets SHALL be usable, and the reason SHALL be reported with the site.

#### Scenario: Namespace configured
- **WHEN** a site configures `fortletIdNamespace: 3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10` and two targets
- **THEN** both targets are usable and the site's namespace is that UUID

#### Scenario: Namespace missing
- **WHEN** a site configures targets but no `fortletIdNamespace`
- **THEN** none of its targets is usable, and the error names the site and the missing namespace

#### Scenario: Namespace not a UUID
- **WHEN** a site configures `fortletIdNamespace: preview`
- **THEN** none of its targets is usable, and the error names the site and the invalid namespace

### Requirement: API keys can come from the environment
The API key of a target SHALL accept the `%env(NAME)%` placeholder of the site configuration, so that the key is not stored in files under version control or in the database. The extension SHALL NOT write API keys to logs, publication records or error messages.

#### Scenario: Key from an environment variable
- **GIVEN** the environment variable `FORTLET_PREVIEW_KEY` is set and the target's API key is `%env(FORTLET_PREVIEW_KEY)%`
- **WHEN** the target is used
- **THEN** the value of the environment variable is sent as the API key

#### Scenario: Key not exposed in errors
- **WHEN** a request to a target fails
- **THEN** the reported error and every log entry contain no part of the API key

### Requirement: Target entries are validated
A target entry SHALL be rejected when its identifier is missing, is not unique within the site, or contains characters other than lowercase letters, digits, `-` and `_`; when its base URL is not an absolute `http` or `https` URL; or when its API key is empty after placeholders are resolved. A rejected entry SHALL NOT be usable for publishing, and the reason SHALL be reported with the site and the identifier.

#### Scenario: Duplicate identifier
- **WHEN** a site configures two targets with the identifier `preview`
- **THEN** neither is usable, and the error names the site and the identifier `preview`

#### Scenario: Missing environment variable
- **GIVEN** the API key is `%env(FORTLET_PREVIEW_KEY)%` and the variable is not set
- **WHEN** the target is requested
- **THEN** the target is reported as not usable because its API key is empty

#### Scenario: Relative base URL
- **WHEN** a target's base URL is `/fortlet`
- **THEN** the target is reported as not usable because the base URL is not absolute

### Requirement: Permission to publish per target
Each target identifier SHALL be offered as a permission that can be granted to backend user groups. A backend user MAY publish to a target only if the user is an admin or belongs to a group that grants the permission for that identifier. The permission SHALL apply to every site that configures a target with that identifier.

#### Scenario: Editor with permission
- **GIVEN** an editor whose group grants the permission for `preview`
- **WHEN** it is checked whether the editor may publish to the target `preview` of any site
- **THEN** the answer is yes

#### Scenario: Editor without permission
- **GIVEN** an editor whose groups grant only the permission for `preview`
- **WHEN** it is checked whether the editor may publish to `production`
- **THEN** the answer is no

#### Scenario: Admin
- **WHEN** it is checked whether an admin may publish to any configured target
- **THEN** the answer is yes

#### Scenario: Permission list follows the configuration
- **GIVEN** the sites configure the identifiers `preview` and `production`
- **WHEN** an admin edits a backend user group
- **THEN** the group's access options offer one permission for `preview` and one for `production`, each labelled with the target's label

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

### Requirement: Languages of a target
A site SHALL choose with the key `fortletLanguages` whether every target publishes all languages of the site (`all`) or each target lists its languages (`perTarget`, the default). With `perTarget`, a target entry MAY list the ids of site languages under `languages`; the default language SHALL always be published, also when it is not listed. Unknown language ids, a `languages` entry with `fortletLanguages: all`, and other values SHALL be reported by the configuration check.

#### Scenario: Languages per target
- **GIVEN** a site with German (0) and English (1), without `fortletLanguages`, and the targets `preview` with `languages: [1]` and `production` without `languages`
- **WHEN** the languages of the targets are requested
- **THEN** `preview` publishes German and English, and `production` German only

#### Scenario: All languages
- **GIVEN** the site sets `fortletLanguages: all` and has German, English and French
- **WHEN** the languages of any of its targets are requested
- **THEN** German, English and French are reported

#### Scenario: Unknown language
- **WHEN** a target lists `languages: [7]` and the site has no language 7
- **THEN** the configuration check reports the unknown language for that target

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

### Requirement: Lifetimes per target
A target entry MAY set `pageLifetimes: false`. Pages and redirect pages SHALL then be sent to that target without `cache`, whatever the mapping file and the page records say. Without the key, or with `true`, lifetimes SHALL be sent. Another value SHALL make the target unusable, with the site, the identifier and the key reported.

#### Scenario: Preview always current
- **GIVEN** the target `preview` sets `pageLifetimes: false` and the page type entry sets `cache: { maxAge: 3600 }`
- **WHEN** a page of that type is published to `preview` and to `production`
- **THEN** the document for `preview` has no `cache`, and the one for `production` carries `maxAge: 3600`

#### Scenario: Invalid value
- **WHEN** the target `preview` sets `pageLifetimes: sometimes`
- **THEN** the target is not usable, and the error names `pageLifetimes`
