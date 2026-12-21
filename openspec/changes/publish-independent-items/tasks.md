# Tasks

## 1. Mapping

- [x] 1.1 Parse the `records` section (table → type, data, slots) and `independent: true` on relation slots, which allows only `relation` and `independent`, and no `independent` slots inside `records` entries. Report a table without TCA, unknown keys and misplaced `independent` with their location. Extend `TypeCheck` to check the item types of `records` against the target. Verify with unit tests of the parser and functional tests of the mapping check.
- [x] 1.2 Build an item from a record with the code of `ContentTreeBuilder::item()` (`ContentTreeBuilder::record()`). Add `ItemMapper` and `ItemDocument`: an item mapped from a record, with the id from table and uid and its files collected separately. Verify with functional tests: data, an embedded relation slot inside the item, an image, a hidden record that is refused.
- [x] 1.3 In `ContentTreeBuilder`, emit `{ "ref": id }` for independent slots. Keep the order, leave out and count invisible records and records of tables without an entry, and collect the referenced records without duplicates; ids are not chained inside included elements. In `ConfiguredPageMapper`, map the referenced records after the page's file collection and put them on `PageDocument::$items`. Verify with functional tests: contact element with two people, a hidden one, an unmapped table, the same person on two pages and through a shortcut with one id, a page whose file usage does not contain the item's image.

## 2. Sending items with pages

- [x] 2.1 Add `ReferencedItems::due()`: the items without a publication on the target, with another checksum or with a failure, and whether any was missing. Verify with functional tests over the publication table.
- [x] 2.2 Publish button and context menu: send due items and the page in one batch, and report the page's outcome plus item failures. Verify with functional tests using the fake target client: first publication sends item then page; unchanged item not sent; changed item sent; rejected item recorded as failure with the page's answer.
- [x] 2.3 Queue: plan due items in front of their page in the same chunk, count them toward the batch size, never split a page from its items, plan each item once per run and target. An unchanged page with only changed items sends the items alone; an unchanged page with a missing item is sent with it. Verify with functional tests of `QueueSender`, including a batch size smaller than a page with its items.
- [x] 2.4 Scheduled run: pages it publishes or republishes carry their due items, at a `BatchPlan` level before all pages. Verify with functional tests of `ScheduledRun` and a unit test of `BatchPlan`.

## 3. Records on their own

- [ ] 3.1 Add the AJAX route `fortlet_publisher_record` (publish, remove) with the token, the permission per target, the mapping entry of the record's site and the visibility check. Verify with functional tests: publish, remove, no permission, unmapped table, record outside a site, hidden record.
- [ ] 3.2 Extract the file-change queries of `PageStateResolver` into a shared service. Add `RecordStateResolver` (not published, published, edited by `tstamp` or file change, failed). Verify that the existing page state tests pass unchanged, and add functional tests for records.
- [ ] 3.3 Show the publish split button with the state per target in the edit form of a record of a mapped table, and add a context menu provider for such records. Verify with functional tests of the button and the menu entries, with and without permission.

## 4. Removing items of records that are gone

- [ ] 4.1 Add `GoneItems::select()`: item publications of a site and target whose record is missing, deleted, hidden, ended, or of a table without a `records` entry. Verify with functional tests of each reason, and that a record waiting for its start time and a visible record without references are not selected.
- [ ] 4.2 Add the removals to the scheduled run after the publications, and count `REMOVED_ITEMS` in the report. Verify with functional tests of `ScheduledRun` and the command output.

## 5. Documentation and integration

- [ ] 5.1 Describe `records` and independent slots in the README with a contact example: when items are sent, publishing records on their own, the state, removal by the scheduled run, and that items stay when no page refers to them. Verify by reading it against the specs.
- [ ] 5.2 In the local TYPO3 13.4 installation against the Fortlet test server, once the test server's template set defines the contact types: map the address records and the contact element, publish a page with contacts, publish a changed contact on its own and check that two pages show the change, hide a contact and run the scheduler task. Verify the results on the server.
- [ ] 5.3 Run `openspec validate publish-independent-items --strict`, PHPStan, unit and functional tests, and confirm all CI jobs pass.
