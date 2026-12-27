# Changelog

## Unreleased

- Publish module rows in the style of the backend: the state on the filter's target only, as icons with their text on pointing in the column "Status", the time of publication in its own column "Published", titles as plain text with the page icon opening the context menu, the page actions as a group of icon buttons (a cloud for publishing and a crossed-out cloud for unpublishing, as now also in the context menus and the edit form, in place of the trash bin), and the state checkboxes in their own row below the other filter fields. A page that cannot be published shows its publish button deactivated, with the reason. Rows stay one line high, so the tree lines are no longer interrupted. The context menu's group is now called "Publish" in place of "Fortlet".
- Publish module as a tree: each row has the page icon of the page tree with its overlays and their text, tree lines as in the page tree overview of the Info module, and buttons to publish or unpublish that page alone on the filter's target. Unpublishing asks first. Folders and other page types that are never published, untranslated pages with translated pages below them, and, with a filter, the pages above the matching ones are shown dimmed; they have no actions and are not counted. The depth replaces paging; the tree shows at most 1,000 rows, with a note, and "Publish the listed pages" names the total.
- Publish module: clicking "Show" loaded the whole backend into the module, once more with each click. The filter form now sends the module's route token. The filter always has a target (the first one unless chosen), and all states start checked: unchecking a state hides those pages, where before the states were ignored without a chosen target.
- Publishing or removing with subpages from the translation of a site's root page (the start page of a language) was refused with "The site of this page has no usable target". The queue now finds the site through the default page, as single-page publishing does; the job covers the translations of the subtree in that language.
- Backend module "Publish" (Web): the page selected in the page tree with its subpages, their state on each target and counts per state, a filter by target and state, publishing and removing with subpages, and "Publish the listed pages", which queues one job with exactly the pages the filter lists. Reads the publication records only; actions go through the queue. Needs a database schema update (new field `selection` on publishing jobs).
- Page translations send `translationOf`, the id of their page in the default language (the start page of a language names the root page), so that targets group a page with its translations for language menus. Translations already on a target get it when they are published again.
- Formatted values in the language of the record: the converter `date` takes an ICU date pattern (`pattern`, also one per language), and the new converter `fileSize` gives sizes such as `514.45 KB`. Mapping a field twice sends raw and formatted values side by side.
- Branch alias: `dev-main` counts as `0.1.x-dev`, so packages that require `^0.1` also accept the main branch.
- A publication that stops at the check of the target's types (target not reachable, type not defined) is recorded as a failed attempt, so the page tree marks the page as failed. The toolbar of publishing jobs no longer counts failed pages as sent.
- Entries for single pages: `pages.single` in the mapping file gives one page, named by a site setting (`setting: search.pageId`) or its id (`page`), a type, data and slots of its own, for the page and its translations. `fortlet:mapping:check` reports entries that name no page.
- SVG images get the width and height of each size, fitted as TYPO3 does, instead of the dimensions of the original.
- New converters for values that follow TYPO3 conventions: `label`, `firstText`, `htmlText`, `pagePath`, `joinedList`, `siteSettingId`, `contentAnchor` and `sectionMenu`. The converter `link` gets the option `part` (`target`, `email`, `mailto`). They read the mapping file and site settings only.
- A converter of the installation with the name of a built-in converter replaces it.
- `id` and `ids` give, for a folder or spacer, the id of the nearest page above it that is not one, where its subpages appear on the target. Lists whose starting point is a folder were empty.
- Videos on YouTube and Vimeo: the converter `onlineMedia` maps the first video of a media field, with sizes of its preview image (made by TYPO3 from the platform's preview and published like other images, or from an image field of the record with `previewField`). `embedUrl` gives the player's address (privacy-enhanced hosts by default, parameters per platform), `mediaId` and `mediaPlatform` the id and platform.
- Failures keep the target's objections: a rejected page records up to 20 violations (place in the data and message), and the page tree, the publish buttons and the toolbar of jobs show the message and the first three. Before, pages sent by a job or the scheduled command showed only "rejected: Invalid page". Needs a database schema update (new field `failure_violations`; `level` of job entries is signed).
- The dialog for publishing with subpages names the pages above that are not on the target and can include them in the job, sent first. Pages above that cannot be published are named with their reason.
- A data property, slot or menu list whose name is a whole number, such as `0`, makes the mapping file invalid. Such names were sent as JSON lists, which targets refuse.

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
