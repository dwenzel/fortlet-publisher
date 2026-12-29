# Changelog

## Unreleased

### Breaking changes / upgrade

- **Publishing mode of records:** each entry under `records` can choose `publish: withPages` (the item follows the pages that refer to it and is removed when none does) or `publish: own` (editors publish and remove it, as before). Without the option, an entry keeps the previous behaviour (`own`); `fortlet:mapping:check` names such entries in a note. Switching an entry to `withPages` removes its unused items from the targets at the next job or scheduled run.
- **Shortcuts are published as redirect pages:** shortcut pages and the pages below them can now be published. A shortcut is sent with `redirect` (the selected page or the parent by its Fortlet id, or `firstChild` for the first and random subpage) and without type, data or slots. This needs Fortlet 0.15.0 or later; an older server refuses shortcuts. Shortcuts need no entry in the mapping file.
- **Database schema update needed:** the new table `tx_fortletpublisher_item_usage`, the field `items_recorded` on publication records, and the fields `source_table` and `source_uid` on job entries. Then run `vendor/bin/typo3 fortlet:usage:rebuild` once, so that the references of pages published before the update are recorded; until then, no unused item is removed.

### Publishing

- **Lifetimes in browsers:** page entries of the mapping file can set `cache: { maxAge }` (seconds, 0 to 31536000), and a page's own cache lifetime (`cache_timeout`) is sent as well and wins; pages without either are sent without a lifetime, as before. Pages that already have a cache lifetime send it with their next publication. The target key `pageLifetimes: false` sends no lifetimes to a target (for targets older than Fortlet 0.13.0, or a preview). A lifetime cannot be recalled from browsers.
- The publisher records, per target, which independent items each published page refers to (new command `fortlet:usage:rebuild` for pages published before).
- Items of `withPages` entries are removed by the job that published or removed the last page referring to them, after its pages; they count as entries of the job. Scheduled runs remove those that jobs left, and say when the references of a target need to be rebuilt.
- Records of `withPages` entries offer only "Update on <target>" in the edit form and the context menu, while their item is on the target and was edited since; publishing and removing them alone is refused.

### Backend

- Shortcuts have rows with state and actions in the Publish module, are part of jobs with subpages and get the publish buttons; new refusal reasons for shortcuts whose selected page does not exist, belongs to another site or has no translation.
- Page tree: a page or folder that holds records published on their own that are not published, edited since or failed on a target shows this in its status bar, merged with the page's own state.
- Records in the Publish module: the records of mapped tables on the selected page or folder are listed below the pages, with their state, usage and the actions of their publishing mode; "Publish the listed records" queues one job of the records that are published on their own. Record jobs show in the toolbar as "Publish N records of <page>".
- Usage of records: the edit form of a record of a mapped table names the published pages that use it, per target; hiding or deleting a record that published pages use shows a warning naming them. The numbers come from TYPO3's reference index (direct relations and one level of included elements).

## 0.2.0 – 2026-12-27

A backend module "Publish" for whole branches and selections of pages, translations that targets can group for language menus, the target's objections kept with failed pages, and new converters for values that follow TYPO3 conventions.

### Breaking changes / upgrade

- **Database schema update needed:** the new field `selection` on publishing jobs, the new field `failure_violations` on publication records, and `level` of job entries is now signed. After the update, run `vendor/bin/typo3 extension:setup -e fortlet_publisher` or Admin Tools > Maintenance > Analyze Database Structure.
- **Mapping files:** a data property, slot or menu list whose name is a whole number, such as `0`, now makes the mapping file invalid. Such names were sent as JSON lists, which targets refuse. Rename them; `fortlet:mapping:check` names them.
- **Context menu:** the group of the publishing entries is called "Publish" in place of "Fortlet". Publishing and unpublishing show a cloud and a crossed-out cloud, also in the edit form; the trash bin is gone. Update screenshots or instructions for editors that name the old label.
- **Translations already on a target** do not name their page in the default language until they are published again; language menus leave them out until then (see the documentation, "Translations published before language menus").

### Publishing

- Page translations send `translationOf`, the id of their page in the default language (the start page of a language names the root page), so that targets group a page with its translations for language menus. Language menus need Fortlet 0.8 or later; older targets ignore the field.
- Failures keep the target's objections: a rejected page records up to 20 violations (place in the data and message), and the page tree, the publish buttons and the toolbar of jobs show the message and the first three. Before, pages sent by a job or the scheduled command showed only "rejected: Invalid page".
- A publication that stops at the check of the target's types (target not reachable, type not defined) is recorded as a failed attempt, so the page tree marks the page as failed. The toolbar of publishing jobs no longer counts failed pages as sent.
- The dialog for publishing with subpages names the pages above that are not on the target and can include them in the job, sent first. Pages above that cannot be published are named with their reason.

### Module

- Backend module "Publish" (Web): the page selected in the page tree with its subpages as a tree, with the page icons and tree lines of the backend, their state on the filter's target and counts per state for each target, a filter by target and state, publishing and removing with subpages, and "Publish the listed pages", which queues one job with exactly the pages the filter lists. It reads the publication records only; branch actions go through the queue.
- Rows in the style of the backend: the state as icons with their text on pointing ("Status"), the time of the last publication ("Published"), titles as plain text with the page icon opening the context menu, and buttons to publish or unpublish one page at once. Unpublishing asks first. A page that cannot be published shows its publish button deactivated, with the reason.
- Folders and other page types that are never published, untranslated pages with translated pages below them, and, with a filter, the pages above the matching ones are shown dimmed; they have no actions and are not counted. The depth chooses the levels; the tree shows at most 1,000 rows, with a note.

### Mapping and converters

- Entries for single pages: `pages.single` in the mapping file gives one page, named by a site setting (`setting: search.pageId`) or its id (`page`), a type, data and slots of its own, for the page and its translations. `fortlet:mapping:check` reports entries that name no page.
- New converters for values that follow TYPO3 conventions: `label`, `firstText`, `htmlText`, `pagePath`, `joinedList`, `siteSettingId`, `contentAnchor` and `sectionMenu`. The converter `link` gets the option `part` (`target`, `email`, `mailto`). They read the mapping file and site settings only.
- Formatted values in the language of the record: the converter `date` takes an ICU date pattern (`pattern`, also one per language), and the new converter `fileSize` gives sizes such as `514.45 KB`. Mapping a field twice sends raw and formatted values side by side.
- A converter of the installation with the name of a built-in converter replaces it.

### Files and media

- Videos on YouTube and Vimeo: the converter `onlineMedia` maps the first video of a media field, with sizes of its preview image (made by TYPO3 from the platform's preview and published like other images, or from an image field of the record with `previewField`). `embedUrl` gives the player's address (privacy-enhanced hosts by default, parameters per platform), `mediaId` and `mediaPlatform` the id and platform.
- SVG images get the width and height of each size, fitted as TYPO3 does, instead of the dimensions of the original.

### Fixes

- `id` and `ids` give, for a folder or spacer, the id of the nearest page above it that is not one, where its subpages appear on the target. Lists whose starting point is a folder were empty.
- Publishing or removing with subpages from the translation of a site's root page (the start page of a language) was refused with "The site of this page has no usable target". The queue now finds the site through the default page; the job covers the translations of the subtree in that language.

### Other

- Branch alias: `dev-main` counts as `0.2.x-dev`.

### Requirements

- TYPO3 13.4 LTS or 14, PHP 8.3 to 8.5, and a Fortlet server 0.1 or later; language menus need Fortlet 0.8 or later.

## 0.1.1 – 2026-12-23

- Published to the TYPO3 Extension Repository (TER), with an `ext_emconf.php`, for installations without Composer.
- Documentation on docs.typo3.org.

## 0.1.0 – 2026-12-23

First release. Tried with a real website of about 1,700 pages on TYPO3 13 (see the [evaluation in the Fortlet documentation](https://dwenzel.github.io/fe-server/evaluation/)). Configuration and interfaces may still change before 1.0.

### Publishing

- Publish pages from the page tree, the edit form, the page module and the list module: alone, with their translations, or with their subpages.
- Publication status in the page tree: what is published, and what was edited since.
- Scheduled command: publishes and removes pages at their start and end times, and sends larger jobs in batches.
- Several targets per site, for example preview and production, each with its own address, API key, languages and way of receiving files.

### Mapping

- Page types, content elements and records mapped to Fortlet types in a YAML file per site; TYPO3 internals do not appear in the published data.
- Converters for project-specific values, registered by a site package.
- Records used on many pages, such as contacts, published once as shared items.
- Selections: lists of pages or records resolved by Fortlet when a page is delivered.
- Translations published as pages of their language.

### Files

- Files uploaded to the target by content digest, or referred to by their address.
- Image data (sizes, alternative text) published with the content.

### Requirements

- TYPO3 13.4 LTS or 14, PHP 8.3 to 8.5, and a Fortlet server 0.1.
