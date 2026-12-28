# Design

## Context

See proposal.md for the motivation. The current state that shapes the approach:

- Records under `records` are published as independent items (`independent-items`). Their state per
  target lives in `tx_fortletpublisher_publication`, like that of pages (`RecordStateResolver`).
- `ReferencedItems` sends the items a page refers to when they are missing or changed on the target.
  It knows the references of the page being sent, but nothing keeps them afterwards.
- `GoneItems` lets the scheduled run remove items of deleted, hidden or expired records. Unused
  items stay.
- The queue (`tx_fortletpublisher_job`, `_job_entry`) holds pages only: `job_entry.page` is a page
  uid. Single records are published synchronously by `RecordActionController`.
- The Publish module (`PublishList`) and the page tree indicator (`PageTreeStatus`) know pages only.
- `tx_fortletpublisher_file_usage` already records, per publication, the files a published document
  used. The item usage follows that pattern.
- TYPO3's reference index (`sys_refindex`) holds the relations of content elements to records, for
  the current state of TYPO3, not for what a target holds.

## Goals / Non-Goals

**Goals:**
- One option per records entry decides the lifecycle; existing mapping files keep working unchanged.
- Removal of unused `withPages` items is exact: it follows what the target holds, not the current
  TYPO3 relations.
- The module and the tree show records with costs bounded per selected page or folder.

**Non-Goals:**
- No server API and no server change.
- No list-view column or icon in TYPO3's record list; the Publish module is the one place.
- No mode for records reached through `ids` converters of other records; usage covers references
  in slots of pages, which is what the target resolves.
- No scheduled publishing of all records of a site; `own` records are published by editors.

## Decisions

### Option name, values and default
`publish: withPages | own` on each `records` entry. The key matches what it decides, and the values
are camelCase like the other mapping values (`independent`, `translated`).

The default is `own`, because `own` is today's behaviour: items are sent with pages when missing or
changed, published and removed by hand, and never removed when unused. With this default an update
changes nothing on any target until an installation opts in to `withPages`.

Alternatives considered:
- **Default `withPages`.** This is better for personal data, but the first run after an update would
  remove every unused item. Types that a list or view selects by query would vanish from the site,
  and nothing on the target would say why.
- **Required option.** This forces a choice, but an update would break every existing mapping file
  at the check and stop publishing until it is edited.
- The mapping check notice is the middle way. Installations see the choice on every check, and
  nothing breaks. A later major version can make the option required.

### `own` records are still sent with their pages
A page that refers to an `own` record the target lacks would otherwise either fail, because the
target rejects references that do not resolve, or be published with a gap. Sending the item with
the page keeps pages whole and matches today's behaviour. Lifecycle "like a page" therefore means
that removal and explicit publication belong to the editor. It does not mean that pages never carry
the item along.

### `withPages` records get "Update", not "Publish" or "Remove"
The request was "usage and state but no publish button". This design keeps that for publishing and
removing, and argues for one exception: "Update" when the item is on the target and was edited.

- Without it, a corrected phone number reaches the target only when an editor republishes one of
  the pages that use the record. Editors would have to find such a page through the usage list and
  publish a page they did not change. Today's single publish covers exactly this case.
- "Publish" for an unused record is pointless, because the next job or run would remove it again.
- "Remove" would contradict the mode, because pages would keep referring to an item that the
  target dropped. Hiding the record is the editor's way to take it off; the warning says what
  happens.

### Usage on the target: `tx_fortletpublisher_item_usage`
The table has the columns `target`, `page_publication` (uid in `tx_fortletpublisher_publication`)
and `item_table` and `item_uid`, with keys on `(target, item_table, item_uid)` and
`(page_publication)`. `Publisher` replaces the rows of a page when it records a successful page
publication, and deletes them when it records a removal. It uses the references the mapped
`PageDocument` already carries.

Alternative: derive usage from `sys_refindex` joined with page publications. That shows the current
TYPO3 relations, not what was sent. A page edited since its publication may have dropped or added
the reference, and removing an item on that basis could break a published page, or keep an item
the target no longer needs. The reference index stays the source for what the backend shows
("used on 12 pages"), where the current TYPO3 state is what editors ask about.

### Who removes unused `withPages` items: the job, with the run as fallback
The job that publishes or removes the last referring page removes the item after its page entries
for that target. It knows exactly which pages changed. The leftover is gone in the same action that
caused it, which matters for personal data. The run only repeats a check for items the job could not
remove: failed removals, pages removed by the run's own end times, and the first run after the
references were rebuilt.

Alternative: the scheduled run only. This is simpler, but leaves items on the target for up to one
run interval after every change, and every run would have to scan all items of all `withPages`
tables.

To find the candidates, a job collects the items that the old references of its pages named, before
replacing them. After its last page entry for a target, it removes those that no usage row names
any more. Removal entries are appended to the job as entries with `source_table` set, so progress,
cancelling and failure reasons work as for pages.

### Queue entries for records
`tx_fortletpublisher_job_entry` gets `source_table` (empty for pages) and `source_uid`. `page`
stays for page entries, so existing queries and the scheduler keep working. `tx_fortletpublisher_job`
gets a new `selection` kind for records, with `page` naming the page or folder that holds the
records. The sender sends record entries with the single-record publication path in batches.

### Module and tree queries
- Records of the selected page: one query per mapped table, `pid = <page>` with TYPO3's
  restrictions for the backend user, default language, paged by 50. It is joined with
  `tx_fortletpublisher_publication` for the state, and the "edited since" check of
  `RecordStateResolver` is done in SQL over `tstamp` and the file reference changes.
- Usage counts: one grouped query per mapped table and shown page of rows. It reads `sys_refindex`
  rows with `ref_table = <table>` and `ref_uid IN (<uids of the shown rows>)` and
  `tablename = 'tt_content'`. That gives elements and their `pid`, and a second join follows
  elements that include them (`ref_table = 'tt_content'`, one level, as TYPO3's shortcut element
  does). Pages are joined with their publications on the chosen target for the "published" part.
- The page list of one record is paged with the same joins, ordered by published first.
- Tree indicator: one grouped query per mapped `own` table over the pages that the tree batch shows
  (`pid IN (...)`), counting records not published, edited or failed per target. Tables are known
  from the site's mapping. The query runs only when the site maps at least one `own` table.

### Warning on hide or delete
A DataHandler hook (`processDatamap_afterDatabaseOperations` for `hidden`, and `processCmdmap` for
`delete`) on mapped tables computes the published usage from the reference index and page
publications. When pages use the record, it adds a flash message that names them. It adds the
warning after saving, because TYPO3 offers no generic way to ask before a field change from a hook.
The edit form notice (FormEngine `FormDataProvider` adding a message above the form) names the
published pages before the editor hides anything, so the editor sees the effect beforehand.

## Risks / Trade-offs

- [Usage in TYPO3 and on the target can differ] → The backend count shows TYPO3 relations, and
  removal follows the recorded references. The usage list shows each page's state ("edited since
  publication"), which explains a difference.
- [The reference index can be outdated] → The counts depend on it, as TYPO3's own "references"
  info does. The documentation names `referenceindex:update`. Removal does not depend on it.
- [Inclusion deeper than one level is not counted] → Usage follows one level of included elements,
  as TYPO3's shortcut element renders. Deeper chains are rare. Removal is exact regardless.
- [The rebuild command maps every published page] → It takes about as long as mapping a full
  publication without sending, minutes for a few thousand pages. It runs once per target after the
  update, and no removal happens before it.
- [Switching an entry from `own` to `withPages` removes unused items at the next job or run] → The
  mapping check notice and the upgrade notes say so. The module shows the usage count beforehand.
- [Removal entries in scheduled runs can be refused] → They follow the reporting of refused entries
  that the related task on scheduled runs defines. They use no separate path.

## Migration Plan

1. Update the extension and run the database update. This adds the usage table and the queue
   columns. Nothing changes on targets: every entry is `own` by default.
2. Run `fortlet:usage:rebuild` per site, or once without arguments for all sites, to record the
   references of published pages.
3. Choose `publish` per records entry. For `withPages`, the next job or scheduled run removes the
   unused items. The module's usage counts show which ones beforehand.

Rollback: set the entries back to `own` or remove `publish`. Items already removed come back when
a page that refers to them is published again.

## Open Questions

- Labels and wording of the module's record section and of the warning will be settled with the
  module screenshot task. They do not change the behaviour.
