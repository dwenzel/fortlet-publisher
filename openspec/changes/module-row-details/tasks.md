## 1. Rows

- [x] 1.1 State icons with text per state, and the time of publication in its own column; verify in the controller test (icon class, title, visually hidden text, the time in its cell).
- [x] 1.2 Plain titles; the page icon opens the context menu when the user may edit the page; load the context menu module; verify in the controller test.
- [x] 1.3 Deactivated publish button with the reason from the page mapper's refusal, and unpublish kept; verify with a hidden, edited page on the target.
- [x] 1.4 Action column as a group of icon-only buttons with a visually hidden heading; verify in the controller test.
- [x] 1.5 On TYPO3 14, use `setPageBreadcrumb()` and `checkRecordEditAccess()`; verify that the 14.3 test run shows no deprecation from the module.

- [x] 1.6 After the first preview: unpublish icon `actions-download` in place of the trash bin, the state checkboxes in their own row below the selections, the table shows "Status" and "Published" for the filter's target only, the cards keep the counts per target; verify in the controller test.
- [x] 1.7 After the second preview: the cloud pair (`actions-cloud-upload` / `actions-cloud-slash`) for publishing and unpublishing in the module, the context menus and the edit form; queued states as blue arrows; the context menu group "Publish"; verify in the controller test.

## 2. Checks

- [ ] 2.1 Show it in the installation on the branch before the PR: tree lines unbroken as in Web > Info, icons, deactivated button; the user confirms.
- [x] 2.2 PHPStan, unit and functional tests on TYPO3 13.4 and 14.3; documentation renders.
- [x] 2.3 Documentation: the editors' page (state icons, the Published column, the deactivated button, the context menu).
- [ ] 2.4 Scheduler task in the installation stays OK on the branch.
