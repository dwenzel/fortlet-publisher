# Tasks

## 1. Ancestors

- [x] 1.1 Add `PageChainReader` and `PageChain` with parent, blocking ancestor and path for a page; verify with functional tests for a page below a folder, below a folder in a folder, below a hidden folder, below a spacer, below a hidden page, below a shortcut, and a page directly below the root

## 2. Mapping and links

- [x] 2.1 Use the parent and the blocking ancestor in `StructurePageMapper` (`map` and `isPublishable`), add the reasons `hiddenAncestor` and `ancestorType` with labels; verify with functional tests of the page mapper and of the controller's message
- [x] 2.2 Build the path in `LinkResolver` from `PageChain`; verify that a link to a page below a folder resolves to its TYPO3 URL path

## 3. Documentation and integration

- [ ] 3.1 Mention pages below folders and the new reasons in the README
- [ ] 3.2 In the local TYPO3 13.4 installation against the Fortlet test server: publish a page below a folder after its parent, and try a page below a hidden page and one below a shortcut
- [ ] 3.3 Run `openspec validate page-parents --strict`, PHPStan, unit and functional tests, and confirm all CI jobs pass
