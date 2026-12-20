# Tasks

## 1. Configuration

- [x] 1.1 Confirm with the Fortlet server that a tree starting at a hidden section page lists its children and that a breadcrumb starting there includes it; adjust the decision on lifted pages if not
- [x] 1.2 Parse `pages.navigation` in `MappingParser` with the four known properties, reusing the property syntax of `data`, and keep it in `MappingConfiguration`; verify with unit tests for a valid configuration, an unknown property and a property without field and converter

## 2. Mapping

- [x] 2.1 Compute the navigation in `ConfiguredPageMapper` through `DataMapper`, leave out empty values, check the kinds of values and add the reason `navigationValue` with a label; verify with functional tests for title, hidden and position from page fields, an empty title, no navigation configured, and a position that is not an integer
- [x] 2.2 Send `hidden` true for pages whose parent was found by skipping folders or spacers; verify with functional tests for a page in a folder and a page directly below its parent
- [x] 2.3 Verify with a functional test that a converter registered by the installation computes `section`

## 3. Documentation and integration

- [x] 3.1 Describe `pages.navigation`, lifted pages and the required server version in the README
- [x] 3.2 In the local TYPO3 13.4 installation against the Fortlet test server with a set that declares menus: publish a few pages with navigation, one hidden and one in a folder, and check the rendered menus and breadcrumb
- [x] 3.3 Run `openspec validate page-navigation --strict`, PHPStan, unit and functional tests, and confirm all CI jobs pass
