## ADDED Requirements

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
