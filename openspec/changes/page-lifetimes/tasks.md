## 1. Configuration

- [x] 1.1 Parse `cache` on page entries (`pages.default`, `pages.types.*`, `pages.single.*`) into the mapping configuration; report invalid values in `fortlet:mapping:check`; unit tests
- [x] 1.2 Target key `pageLifetimes` (boolean, default true) in `Target` and the configuration parser, with the configuration check; unit tests

## 2. Mapping

- [x] 2.1 `ConfiguredPageMapper`: add `cache` from the page's `cache_timeout`, else from the entry, else from `pages.default`; translated pages fall back to the default page's value; functional tests
- [x] 2.2 `StructurePageMapper`: redirect pages carry `cache` from `cache_timeout` only; functional test

## 3. Publishing

- [x] 3.1 Leave `cache` out for targets with `pageLifetimes: false` when mapping for that target (all publishing paths pass it), so the checksum matches what is sent; functional tests for both target kinds

## 4. Documentation and checks

- [x] 4.1 Mapping reference (`cache` on page entries), target configuration (`pageLifetimes`), editors' note on the cache lifetime field, the warning that a lifetime cannot be recalled, and how to republish after a change; CHANGELOG
- [x] 4.2 All tests, PHPStan, coding standard, `openspec validate --all --strict`
