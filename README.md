# Fortlet Publisher

TYPO3 extension that publishes content as pure data to one or more Fortlet
targets, for example a preview and a production server.

Fortlet is a frontend server that stores pages and items and renders them with
a template set. This extension maps TYPO3 content to the page and item types of
that template set and sends the data, without HTML, to the Fortlet backend API.

Status: early development. Pages can be published one at a time or with their
subpages, from the page tree, the edit form, the page module and the list
module, with their content, images and files as configured in a mapping file
per site. Records that appear on many pages, such as contacts, can be published
as independent items that pages refer to. Page translations can be published
to the targets that receive their language.

## Planned features

- Publish pages and records automatically in batches, or explicitly by an editor.
- Each publication carries all the data it needs.
- Configurable mapping from TYPO3 content (content elements, records and their
  subtypes) to Fortlet type names. TYPO3 internals do not appear in the
  published data.
- Deterministic UUIDs (version 5) derived from table and uid, so that
  republishing addresses the same page or item.
- Several targets, each with its own URL, API key and file host, or with
  files uploaded to the target.
- Images in the sizes the templates need, scaled by TYPO3, with absolute
  addresses.

## Requirements

- TYPO3 13.4 LTS or 14
- PHP 8.3, 8.4 or 8.5

## Installation

```bash
composer require dwenzel/fortlet-publisher
```

Extension key: `fortlet_publisher`

After installing or updating the extension, set it up so that its database
tables (publications, queue, cache of file digests) exist:

```bash
vendor/bin/typo3 extension:setup -e fortlet_publisher
```

## Configuration

### Targets

Each site declares the Fortlet servers it publishes to in its site
configuration (`config/sites/<site>/config.yaml`), next to an id namespace:

```yaml
fortletIdNamespace: 3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10
fortletTargets:
  - identifier: preview
    label: Preview
    baseUrl: 'https://preview.example.org'
    apiKey: '%env(FORTLET_PREVIEW_KEY)%'
    fileBaseUrl: 'https://cms.example.org'
  - identifier: production
    label: Production
    baseUrl: 'https://fortlet.example.org'
    apiKey: '%env(FORTLET_PRODUCTION_KEY)%'
```

- `identifier`: unique within the site; lowercase letters, digits, `-` and `_`.
  It also names the permission to publish to the target (see below).
- `label`: shown to editors; defaults to the identifier.
- `baseUrl`: absolute `http` or `https` URL of the Fortlet server.
- `apiKey`: the key the server expects in the `X-Api-Key` header. Use an
  `%env()%` placeholder and set the variable in the environment of the web
  server and the CLI, so that the key is neither in files under version control
  nor in the database. TYPO3 stores the resolved site configuration in its core
  cache; flush the caches after changing a variable.
- `files` (optional): how the target receives files, `external` (default) or
  `upload`. See [Files on the target](#files-on-the-target).
- `fileBaseUrl` (optional, for external files): absolute `http` or `https`
  address of the host that serves the CMS's files (images, documents) to
  visitors of this target. File addresses in the data sent to the target are
  completed with it. Without it, the scheme and host of the site's base URL are
  used; a site whose base has no host needs it. Addresses a storage gives as
  absolute (for example a storage on a content delivery host) are sent
  unchanged.
- `languages` (optional): ids of the site languages the target receives
  besides the default language, which every target receives, for example
  `languages: [1]`. See [Translations](#translations).

A target with an invalid entry, or with an API key that is empty after the
placeholder is resolved, cannot be used. The reason names the site and the
target.

### Files on the target

A target receives the files the data names (images in their sizes, documents,
links to files) in one of two ways:

- `files: external` (default): as absolute addresses on a file host, see
  `fileBaseUrl`. Visitors load the files from that host.
- `files: upload`: the files are uploaded to the Fortlet server, which stores
  and delivers them. The data names each file as `/files/<digest>/<name>`:
  the SHA-256 of the content sent and the original's name with the extension
  of that content, for example `/files/3f1c…/team.webp` for a scaled size of
  `team.jpg`. Scaled sizes, originals, SVG files and files on storages with
  absolute addresses are uploaded alike. Files without a public address are
  left out as for external targets; online media (videos on a platform) keep
  the platform's address. Requires a Fortlet server that stores files.

```yaml
fortletTargets:
  - identifier: preview
    label: Preview
    baseUrl: 'https://preview.example.org'
    apiKey: '%env(FORTLET_PREVIEW_KEY)%'
    files: upload
```

Before a page, item or shared document is sent to such a target, the
publisher asks it which of the document's files it lacks and uploads those;
files it holds are not sent again. A batch (with subpages, from the queue, in
scheduled runs) asks and uploads once for all its entries. Uploads have a time
limit of 60 seconds per file.

If a file cannot be uploaded, the documents that name it are not sent and
count as failed. The message names each file with the start of its digest and
the reason: refused as too large or as a type the server does not allow, the
content did not match, the file could not be read, or the request failed. The
other entries of a batch are sent.

The digest of a file is kept in the cache `fortlet_publisher_digests` (its
tables are created by `extension:setup`) and computed again only when the file
changed. After flushing the caches, the
first publication reads every file again.

To move a target from a file host to uploads: update its server, set
`files: upload`, flush the caches and publish the site again with subpages.
The pages do not show as edited, because only the addresses change. The server
removes files no document refers to any more after its retention period.

### Id namespace

`fortletIdNamespace` is a UUID, required when the site has targets. The ids of
published pages and items are derived from it (UUID version 5 of the namespace
and the record), so that publishing a record again addresses the same page or
item on every target. Generate it once per site, for example with
`uuidgen | tr A-Z a-z`.

- Keep it when the database is copied to another installation that should keep
  addressing the same content on the targets.
- Use a different one for an installation that publishes to the same server but
  must not overwrite the content of the first, for example a test copy.
- Changing it gives every record a new id; what was published under the old ids
  stays on the targets until it is removed.

### Permissions

Admins may publish to every target. Other backend users need the permission
for the target's identifier, granted through a backend user group (Access
Lists, section "Fortlet Publisher: publish to target"). The permission applies
to every site with a target of that identifier; which pages a user can reach
still follows from the user's page mounts. Only usable targets are offered in
the list.

## Publishing a page

### From the page tree

The context menu of a page offers a submenu "Fortlet" with "Publish to
<target>" and "Remove from <target>" for every usable target of the page's site
the user may publish to. Each entry affects only this page, not its subpages or
content. A notification reports the outcome; if the target rejects the page,
its validation messages are shown. The API key never appears in a message.

A page can be published once its parent page is on the target; the root page
of the site comes first. Removing a page that still has subpages on the target
is refused by the target.

Publishable are all page types except links, shortcuts, mount points, backend
sections, spacers, folders and recycler pages, in the default language, not
hidden and within their start and end time. Page types added by the installation are publishable without
configuration.

A page whose start time lies ahead can still be chosen for publishing: nothing
is sent, the page waits on that target and is published there by the scheduled
run once its start time is reached (see [Start and end times](#start-and-end-times)).
Removing it from that target ends the wait.

Folders and spacers do not appear in the URLs of the pages below them, as in
TYPO3: such a page is published below the nearest page above that is not a
folder or spacer, hidden or not. A page below a hidden page, below a page
outside its start and end time, or below a page of another type that is not
published (for example a shortcut), cannot be published; the message names
that page.

### From the header bar

The header bar of the edit form of a page, the page module and the list module
has two buttons. In the edit form they act on the edited page, in the modules
on the page selected in the page tree.

- "Publish" lists every usable target the user may publish to, each with the
  page's state there: not published, published, edited since publication, or
  last attempt failed, and whether it waits for its start time. It is missing
  for pages that cannot be published.
- "Unpublish" lists the targets the page is published on or waits on. It is
  shown also for a page that can no longer be published, for example after it
  was hidden.
- For a page with subpages, both buttons also offer "<target> with subpages…",
  which opens the same dialog as the context menu (see
  [With subpages](#with-subpages)).

The buttons appear only for a single stored page in the default language, not
for translations, content elements or forms with several records. In the edit
form, a page with unsaved changes is not published; the user is asked to save
first. After an action the view reloads and shows the new state.

### With subpages

For a page with subpages, the context menu also offers "Publish with subpages
to <target>", and "Remove with subpages from <target>" when the page or a page
below it is on the target or waits there. The header bar buttons offer the same.
The entry opens a dialog to choose the depth: the page and one to four levels
below it, or all levels. For each depth it shows how many pages the job covers
and how many are left out, by reason (hidden, below a hidden page, page types
that are not published, outside the start and end time, no access, and so on).

Confirming the dialog does not send anything yet: it queues a job with one entry
per page. Pages the user may not see are left out. A page has at most one
queued action per target; queueing it again replaces the older entry. The
scheduled command (see [Start and end times](#start-and-end-times)) sends the
queued entries in batches of at most `batchSize`: publications from the top
down, removals from the deepest level up. Each page is mapped when it is sent,
so changes made after queueing are published. A page that can no longer be
published by then fails with its reason; a page whose start time lies ahead
waits, as when published alone. If a batch request fails as a whole, its entries
stay queued for the next run. **Without the scheduler task, queued jobs are not
sent.**

The toolbar item "Fortlet publishing jobs" lists the user's jobs (all jobs for
admins) that are not finished, or finished within the last 24 hours: sent of
all, failed and cancelled entries, and the failed pages with their reasons. Its
badge counts the pending jobs. The list refreshes every 10 seconds while a job
is pending. The editor who queued a job, or an admin, can cancel it there; the
entries not yet sent are dropped. Finished jobs are deleted after 30 days.

### Status

The page tree shows a thin bar at the right edge of each page with a publication
record or a queued entry, for the targets the user may publish to. Its text
lists per target: published, edited since its publication (see below), last
attempt failed, waiting for the start time, or queued for publication or
removal. The
bar's colour follows the most important state: failed (error), edited
(warning), queued (notice), waiting (information), published (success). Tree
and buttons use the same rules. The status is read from
the local records only; loading the tree or the buttons sends no requests to
targets.

A page counts as edited on a target when, after its publication there:

- the page or one of its content elements was saved, including nested and
  deleted elements (for a page translation: the translation, its default page,
  and the elements of its language and of all languages);
- a file reference in a field its data was read from was added, changed (for
  example its crop or alternative text) or deleted. This covers the page, its
  content elements, records published with them and data mapped from other
  records, such as a section's root page;
- the metadata of a file its data contains, in the default language, was
  changed (translations of the metadata do not count);
- such a file was replaced, renamed, moved, given new contents, or removed;
- for a page translation: its place changed, because a translation above it
  became publishable or stopped being so (see [Translations](#translations)).

The files and file reference fields are recorded with each publication while
the page is mapped, including files linked in texts and link fields. Files a
field leaves out, for example by `fileTypes`, are not recorded. Pages published
before the extension recorded files are tracked from their next publication.
Other changes to records the content only refers to, for example addresses, do
not count.

Nothing is sent or queued when a file changes: the pages are only marked, and
editors decide when to publish them again. When a queued job finds that a
page's data did not change, it sends nothing and the page counts as published
from then on, with its files recorded again.

## Start and end times

A page is published only within its start and end time, and only while the
pages above it are; folders and spacers above it do not count. Content elements
outside their start and end time are left out of the page's data. The target
knows nothing of these times: the extension publishes and removes pages when
the times are reached, with the command

```bash
vendor/bin/typo3 fortlet:publish:scheduled [site] [target]
```

Without arguments it acts on every site and every target. Each run looks at the
start and end times reached since the previous run on that target and

- publishes pages that wait for their start time,
- removes published pages whose own end time, or the end time of a page above
  them, was reached, the pages below first,
- republishes published pages whose content elements started or ended, if their
  data changed,
- then sends the queued jobs of that target (see [With subpages](#with-subpages)).

The first run on a target only notes its time; it does not act on the past.
Changes are sent in batch requests of at most `batchSize` entries (extension
configuration, default 50), and each result is recorded as for a single
publication. A rejected entry does not stop the others. If a batch request fails
as a whole, for example because the target cannot be reached, the next run sends
its entries again. A run takes a lock per site and target, so overlapping runs
do not act twice.

Add the command to the TYPO3 scheduler (task "Execute console commands") or to
cron, every few minutes: pages change on the target up to one interval after
their time. The command reports per site and target the pages published,
removed and republished, the independent items removed, the queued entries sent
and failed, and every failure with its page or item and reason; it exits with an
error code if anything failed.

Without the command, pages outside their time window are still refused when
publishing, but waiting pages are not published and ended pages stay on the
target.

## Translations

By default a target receives the default language only. A site chooses how
targets receive other languages with `fortletLanguages`:

```yaml
fortletLanguages: perTarget   # default: each target lists its languages
fortletTargets:
  - identifier: preview
    label: Preview
    baseUrl: 'https://preview.example.org'
    apiKey: '%env(FORTLET_PREVIEW_KEY)%'
    languages: [1]
```

With `fortletLanguages: all`, every target receives every enabled language of
the site, and targets must not list `languages`.

A page translation is published as a page of its own, with an id derived from
its own uid. It can be published when its default page can be (type,
visibility, start and end time of the default page and the pages above it), and
when the translation itself is visible and inside its start and end time. The
root page's translation is the start page of the language: it is placed below
the root page, with the language's path segment as slug (`en` for the base
`/en/`) and the language's locale. A language needs a base of one path segment
on the domain of the default language; languages on other domains are not
published.

The place of a translation follows its default page: it is placed below the
translation of the nearest page above (folders and spacers skipped) that has a
publishable translation in its language, otherwise below the start page of the
language. Its slug is the last segment of its own URL path. In TYPO3 the
translated parent may be missing; the page then moves up on the target, and
menus hide it as TYPO3's menus of the language would not reach it. As for the
default language, the target refuses a page whose parent it does not hold yet:
publish the parent first, or use "with subpages". Two translations lifted to
the same parent can meet with the same slug; the target refuses the second, and
the message names it. Rename one of the URL paths in that case.

When a translation becomes publishable or stops being so (created, shown,
hidden, deleted, moved, or at its start and end time), the published
translations below it whose place changes are queued for the targets that hold
them, and count as edited until they are sent.

The content of a translation follows the fallback type of the site language,
as TYPO3 shows it:

- `strict`: the translations of the default elements, in the default order,
  and elements of the language without a default element; untranslated
  elements are left out.
- `fallback`: as `strict`, with the untranslated default elements.
- `free`: the elements of the language alone, in their own order.

Elements of all languages appear in every language. Children of containers may
name the default container or its translation as parent. A translated element
has its own file references. Records the content refers to (for example
contacts) are used in their translation; in a `strict` language a record
without translation is left out, otherwise the fallbacks of the site language
apply. Translated records are items of their own. Links to pages lead to the
page's translation, or follow the fallbacks; in a `strict` language a link to
a page without translation has no address. Menu lists hold the translations of
their pages by the same rule.

In the backend, the edit form of a translation and the page module showing one
language offer the buttons for the translation, with entries for the targets
that receive its language. A default-language page offers "with translations"
per target, which publishes the page and its translations in the target's
languages in one request. Removing a default-language page from a target also
removes its translations there. "With subpages" on a translation covers the
translations of the pages below in the same language.

## Page data

Every page is sent with its structure: id, parent, name, slug (the last
segment of the URL path), the root flag, title and description as metadata,
and on the root page the locale of the site's default language.

A site without a mapping file is published with this structure only; the
target uses its default page type. With a mapping file, each page also gets
a Fortlet page type, data, and slots holding its content elements as items.

### Mapping file

The site configuration names the file, as an extension path or a path
relative to the project root:

```yaml
fortletMapping: 'EXT:my_sitepackage/Configuration/Fortlet/mapping.yaml'
```

The file maps page types (by their number) and content types (by their
content type key) to the type names of the Fortlet template set, columns and
nested content to slots, and fields to data properties:

```yaml
pages:
  default:                          # page types without an own entry
    type: page
    slots:
      main: { column: 0 }
  types:
    '120':
      type: event
      data:
        start: { field: event_start, as: date }
      slots:
        main: { column: 0 }
content:
  types:
    text:
      type: text
      data:
        headline: header            # short for { field: header, as: text }
        body: { field: bodytext, as: richtext }
        more: { field: header_link, as: link }
    two_columns:                    # a grid or container element
      type: columns
      slots:
        left: { parentField: grid_parent, column: 201 }
        right: { parentField: grid_parent, column: 202 }
    accordion:                      # inline child records
      type: accordion
      slots:
        panels:
          relation: panels
          type: panel
          data: { title: title, body: { field: body, as: richtext } }
    contacts:
      type: contacts
      data:
        people:
          field: addresses
          as: records
          data: { name: name, email: email }
    shortcut:                       # replaced by the elements it refers to
      include: records
```

The keys of the file are names of this installation; they are not part of the
published data. A page type without own entry and without `default` cannot be
published. Content elements of a type without entry are left out.

A slot of a page is fed from a column. A slot of a content element is fed
from the elements that name it in a parent field (optionally only those in one
column), or from the records of a relation field, mapped to the given item
type. Elements and records are sent in their order.

Content elements that are hidden, outside their start and end time,
restricted to user groups, of a type without entry, or in a column no slot is
fed from are not published, with everything nested in them. The message after
publishing says how many were left out and why.

Items get ids derived from their table and uid, like pages. Elements included
by another element get ids derived from both, so the same element can appear
on several pages.

A mapping file that is missing or invalid makes the site's pages not
publishable; the message names the file and the location of the first problem.

### Independent items

Records that appear on many pages, such as contacts, can be published once as
independent items, which slots refer to instead of embedding a copy. The
section `records` maps the records of a table to an item type, with data and
slots as for content types. A relation slot with `independent: true` then
holds references to the items of the related records, in their order:

```yaml
content:
  types:
    contact_list:
      type: contact-list
      data:
        headline: header
      slots:
        contacts: { relation: tx_contacts, independent: true }   # a relation field to tt_address
records:
  tt_address:
    type: contact
    data:
      firstName: first_name
      lastName: last_name
      contactEmail:
        as: object
        data:
          url: { field: email, as: link }
          label: email
```

A record has the same item, with an id derived from its table and uid,
wherever it appears, also in included elements. An independent slot takes only
`relation` and `independent`; type and data come from the table's entry, so a
record is mapped the same way everywhere. Slots inside a `records` entry may
embed related records, but not refer to independent items. Related records that
are hidden, deleted, outside their time window, restricted to user groups, or of
a table without entry are left out and counted as content elements are. Email
addresses are sent plain; the Fortlet server protects them while rendering.

**When items are sent.** Publishing a page sends, in the same request and before
the page, the items it refers to that the target does not hold, that changed
since their last publication there, or whose last attempt failed. Queued jobs
and the scheduled command do the same, and send each item only once per run. A
page whose own data is unchanged is sent again if an item it refers to was
missing on the target, because the target drops references with the item. An
item that is rejected is reported, but does not fail the page sent with it.

**On their own.** The edit form and the context menu of a record of a mapped
table offer publishing its item to each target the editor may publish to, and
removing it, with its state per target (not published, published, edited,
failed). A record counts as edited when it, or a file or file reference field
its item used, changed after the publication. Publishing a record sends its
item only; the pages that refer to it show the new version without being sent
again, and their state does not change.

**Removal.** The scheduled command removes, after its publications, the items
of records that were deleted or hidden, whose end time was reached, or whose
table has no entry in the mapping file any more. A record waiting for its start
time stays. A site whose mapping file is missing or invalid has no items
removed. Items stay on the target when no page refers to them any more, and
removing a page does not remove its items.

### Converters

`as` names the converter that computes a property from its field; the default
is `text`. `{ value: ... }` sets a fixed value.

| Converter | Result | Options |
|---|---|---|
| `text` | the value as a string | `stripTags: true`: plain text, with markup removed, entities decoded and white space collapsed, e.g. for teaser texts that templates shorten |
| `integer`, `number` | a number; other values are left out | |
| `boolean` | true for a set checkbox | |
| `date` | ISO 8601, from a timestamp or a date field, in the time zone of the installation (`SYS.phpTimeZone`) | `format`: `datetime` (default) or `date`; `time`: a field of the same record with the time of day in seconds since midnight (a TYPO3 time field), set on the date; 0 counts as not set and leaves the property out; only with `datetime`; `fallback`: a field of the same record, read when the own field holds no date |
| `lines` | a list of the non-empty lines | |
| `richtext` | markup with resolved links | |
| `link` | the resolved address of a link field | |
| `flexform` | a value of a FlexForm field | `path` (field name, e.g. `settings.limit`), `convert` (converter for the value, by name or with options, e.g. `{ as: map, values: {...} }`) |
| `records` | the related records as a list of objects | `data`: properties of each record |
| `object` | an object of properties of the same record; reads no field | `data`: its properties, which may again be objects |
| `map` | the entry of a table for the field's value, compared as text; an entry may be a list | `values`: the table; `default`: for other values (without it, they are left out); `list: true`: look up each comma-separated part and give the list of the entries found |
| `ids` | the Fortlet ids of the related records, in the order of the relation; hidden records left out, translations give the id of their default-language record | `table`: read the value as a comma-separated list of uids of this table, as FlexForms store it; `translated: true`: in another language, the ids of the records in that language (see [Picked entries](#picked-entries)) |
| `id` | the first id `ids` gives | as `ids` |
| `selection` | a selection of pages or items that the target resolves at delivery; reads no field | see [Lists of pages](#lists-of-pages) |
| `present` | true if the field has a value (not empty, blank or `0`) | |
| `flags` | the entries of the fields of the same record that have a value (as for `present`), as one list in the order of `values`, without repeats; left out when none has a value; reads no field | `values`: field names with their entries, e.g. `{ hide_image: [picture, eventDate], hide_text: text }` |
| `image` | an object for the first published file reference of the field | `data`: its properties; `sizes`; `cropVariant`; `fileTypes` (see [Images](#images)) |
| `images` | a list with an object for each published file reference | as `image` |
| `file`, `files` | as `image` and `images`, for files that are not shown as images, such as documents | as `image` |
| `fileUrl` | the address of the original file, for files of every type; only in the `data` of an image or file; reads no field | |
| `imageUrl`, `imageWidth`, `imageHeight` | address, width and height of a size of the image; only in the `data` of an image; read no field | `size`: a name from the image's `sizes` |

Templates often expect data in a shape the record does not have. For example:

```yaml
data:
  pageTitle:                        # { headlineH1: { headline: "About us" } }
    as: object
    data:
      headlineH1: { as: object, data: { headline: title } }
  modifier:                         # "right" for 25, "above" otherwise
    field: imageorient
    as: map
    values: { 0: above, 25: right }
    default: above
  hide:                             # ["email", "phone"] for 4, nothing for 0
    field: layout
    as: map
    values: { 0: [], 1: [phone], 4: [email, phone] }
  hasText: { field: bodytext, as: present }
```

Links are resolved for the Fortlet site: pages of the same site become their
path there (for example `/about/team`), pages of other sites their URLs, files
their address for the target (see [Files on the target](#files-on-the-target));
external, mail and phone links stay as they are. Links that cannot
be resolved are removed and their text is kept. Properties without a value
(empty text, empty list) are left out.

An installation adds a converter by implementing
`Dwenzel\FortletPublisher\Mapping\Converter\Converter` in an autoconfigured
service; its `name()` is the value of `as`. A converter that computes its value
without a field of its own also implements
`Dwenzel\FortletPublisher\Mapping\Converter\ReadsNoField`; properties using it
then name no field. The `ConversionContext` passed to `convert()` holds the
record, the site and the target the data is mapped for; its `mapData()` maps
properties of another record with all converters, images included, for
example the header data of a section's root page.

### Lists of pages

Lists such as the latest news or events are not published as entries. The
content element publishes a selection, and the Fortlet server picks the pages
each time it delivers the page. The list stays current without publishing the
page that shows it again; it shows the pages published on the target.

```yaml
content:
  types:
    teaser_list:
      type: teaser-list
      data:
        entries:
          as: selection
          pick: pages                 # or items
          types:                      # required
            field: pi_flexform
            as: flexform
            path: settings.pageTypes
            convert: { as: map, list: true, values: { 300: news, 302: event } }
            otherwise: [news, event]  # when no page type is selected
          filter:
            - property: categories
              in: { field: pi_flexform, as: flexform, path: settings.categories, convert: { as: ids, table: sys_category } }
          order:
            - { property: sortDate, direction: desc }
          limit: { field: pi_flexform, as: flexform, path: settings.maxItems, convert: integer, otherwise: 6 }
          below: { field: pi_flexform, as: flexform, path: settings.startingpoint, convert: { as: id, table: pages } }
```

- `pick` and `order` are written as they are sent. `order` lists properties of
  the picked pages, each with `direction` `asc` or `desc`.
- `types`, `limit`, `offset`, `below` and the value of each filter (`equals`,
  `in`, `from` or `to`) are computed from the element like any property. A
  number or a list is a fixed value; a text names a field, so a single fixed
  type is written `{ value: news }`.
- Each of them may have a fallback, `otherwise`, used when its value is empty.
  Without one, an empty setting does not restrict: the filter, `limit`,
  `offset` or `below` is left out. Without types, the whole property is left out.
- One type is sent as a text, several as a list. Several types need a Fortlet
  server that accepts a list of types.
- `below` is a single page with its subtree; of several starting points, the
  first is used. Starting points without their subtree are not supported.
- The server orders the pages by properties. Lists picked by hand keep their
  own order: see [Picked entries](#picked-entries).

The server leaves out the page that shows the list and keeps to its language.
The pages a list picks need the properties it filters and orders by, for
example:

```yaml
pages:
  types:
    '300':
      type: news
      data:
        sortDate: { field: lastUpdated, as: date, format: date }
        categories: { field: categories, as: ids }
```

A category gives the same id in the page's `categories` and in the list's
filter, so `in` matches a page with any of the selected categories.

#### Picked entries

Lists of pages or items that editors pick in a relation field, in their own
order, are selections with `ids`:

```yaml
content:
  types:
    teaser_list_static:
      type: teaser-list
      data:
        entries:
          as: selection
          pick: pages
          ids: { field: selected_pages, as: ids, translated: true }
          limit: 6                    # optional, as `types`
```

- The picked pages are referenced, not copied: a picked page that is
  published again shows its new state in the list, without publishing the
  list's page.
- `types` is optional; `filter`, `order` and `below` are not allowed with
  `ids`. When nothing is picked (or every picked record is hidden), the whole
  property is left out, also with `types`.
- `translated: true` gives, for an element in another language, the ids of the
  picked records in that language. A record without a translation follows the
  fallbacks of the site language: with `fallbackType: strict` it is left out;
  otherwise the first visible version in the languages of `fallbacks` is used,
  for example the page in the default language.
- The target must accept selections with `ids` (Fortlet server with the change
  `picked-lists`). It skips ids it does not hold, never picks the page that
  shows the list, and does not apply its language rule to listed ids.

### Images

`image` and `images` publish the files of a file reference field. Their
`data` is mapped against each file reference: fields such as `alternative`,
`title` and `description` are read from the reference, and where it leaves
them empty, from the file's metadata. `sizes` names the sizes the templates
need, each with any of `width`, `height`, `maxWidth` and `maxHeight` in
pixels; `imageUrl`, `imageWidth` and `imageHeight` give the address and the
dimensions of a size, and `object` shapes them:

```yaml
data:
  picture:                          # { sources: { small, medium }, img: { src, width, height, alt } }
    field: assets
    as: image
    cropVariant: default            # the default
    sizes:
      s: { maxWidth: 320 }
      m: { maxWidth: 640 }
      l: { maxWidth: 1280 }
    data:
      sources:
        as: object
        data:
          small: { as: imageUrl, size: s }
          medium: { as: imageUrl, size: m }
      img:
        as: object
        data:
          src: { as: imageUrl, size: l }
          width: { as: imageWidth, size: l }
          height: { as: imageHeight, size: l }
          alt: alternative
```

- `fileTypes` limits the published references to files of the listed types
  (`image`, `video`, `audio`, `text`, `application`), for example
  `fileTypes: [image]` for a media field that also holds videos.
- Hidden and deleted references, references outside their time window and
  missing files are left out; a field without a published reference leaves
  the property out.
- Each size is cut from the crop variant of the reference and scaled when the
  page is published, also when it is published from the backend, where TYPO3
  would otherwise scale it on the first request. Its address follows the
  target's way of receiving files (see [Files on the target](#files-on-the-target)). The published data does not depend on the file
  permissions of the editor who publishes.
- An SVG file is published as the original for every size, with the
  dimensions of its metadata. A file that is not an image, such as a PDF, gives
  its address for every size and no dimensions.
- A size may name its own crop variant, which replaces `cropVariant` for that
  size only, for example `sizes: { s: { maxWidth: 640 }, m: { maxWidth: 360, cropVariant: portrait } }`.
- `fileUrl` gives the address of the original file, without a size. In the
  data of an image or file, the file's own fields `name`, `size` (bytes) and
  `extension` can be read like other fields. A list of documents:

  ```yaml
  downloads:
    field: media
    as: files
    data:
      url: { as: fileUrl }
      title: title                  # of the reference, else of the metadata
      name: name
      size: { field: size, as: integer }
      extension: extension
  ```
- Scaled files are kept in the storage's processing folder. When they are
  removed (for example with "Remove temporary assets"), publish the pages again.
- Changing a file, its metadata or a file reference marks the pages using it
  as edited (see [Status](#status)).

`fortlet:mapping:check` reports an image without `data`, unknown file types, unknown dimensions,
dimensions that are not positive whole numbers, sizes an image does not
define, invalid crop variants of sizes, `imageUrl`, `imageWidth` or `imageHeight` outside the `data` of
an image, and `fileUrl` outside the `data` of an image or file.

### Navigation

Fortlet servers that render menus read a page's navigation: its menu title,
whether it is hidden from menus, its position among its siblings, and whether
it starts a section of the site (menus can start there). The mapping file
configures it under `pages.navigation`, with the same property syntax as data:

```yaml
pages:
  navigation:
    title: nav_title
    hidden: { field: nav_hide, as: boolean }
    position: { field: sorting, as: integer }
    section: { as: subSite }   # a converter of the installation
```

Only the configured properties are sent, and without `pages.navigation` no
navigation is sent at all, so targets without menu support keep working.
Sending it needs a Fortlet server that accepts `navigation` on pages. An
empty title is left out, and the target then uses the page title. `hidden`
and `section` must be booleans and `position` an integer; another value stops
the publication with a message naming the property.

A page in a folder or spacer is sent as hidden from menus, whatever `hidden`
computes: its parent on the target is the page above the folder, and TYPO3's
menus of that page do not reach it either. Menus that start at such a page
(for example as a section) still list its children.

Which pages start a section depends on the site, so the extension leaves it to
a converter the installation registers. After a page is moved, TYPO3 may
renumber its siblings; republish them if the order on the target is wrong.

### Menu lists

Some menus list pages a site chooses: a footer or meta menu with the pages of
a folder, a menu of a few named pages. Fortlet servers with composed menus
read such lists from the pages that carry them, in `navigation.menus`; a page
without a list of a name uses the list of the nearest page above it that has
one. The mapping file configures the lists under `pages.navigation.menus`,
each with the source that computes it:

```yaml
pages:
  navigation:
    title: nav_title
    menus:
      meta:
        as: folder
        folder: { as: siteSetting, setting: meta.folder }
      footer:
        as: folder
        folder: { as: footerFolder }   # a converter of the installation
        whenEmpty: inherit
      accessibility:
        as: pages
        entries:
          - page: { as: siteSetting, setting: accessibility.signLanguage }
            values: { isSignLanguage: true }
```

The source `folder` lists the subpages of the folder whose id the property
`folder` computes. A page for which it computes no value carries no list. For
a folder without visible pages, `whenEmpty: empty` (the default) sends an
empty list, an empty menu; `whenEmpty: inherit` sends none, so the list of a
page above applies, such as the site's default footer for a sub-site whose
own footer folder is empty. The source `pages` lists the pages its entries
name, each with optional `values` for the template; the names `title`,
`path`, `active`, `current` and `external` are reserved.

Entries follow TYPO3's menus. Pages that are hidden, kept out of menus,
outside their publication period or restricted to user groups are left out,
and so are folders and spacers. A shortcut is sent as its target page with the
shortcut's title, a link page as its address (or as the page it links to) with
its title; every other page as a reference, and the target shows the page's
own menu title.

The converter `siteSetting` reads a site setting by its dotted path. It gives
a value on the site's root page only, so lists from site settings are carried
by the root page. Where a site keeps folder ids elsewhere, such as in the
templates of its sub-sites, the installation registers a converter that reads
them. An installation adds a source by implementing
`Dwenzel\FortletPublisher\Menu\MenuListSource` in an autoconfigured service;
its `name()` is the value of `as`.

A list is sent with the page that carries it. After pages of a menu folder
have changed, publish that page again (usually the site's root page or the
start page of a sub-site). Sending lists needs a Fortlet server with composed
menus.

### Shared documents

Some data belongs to no page: the texts of a site's interface, such as
"Search" or "Close menu", or settings every page uses. Fortlet servers that
support shared data store such documents by name, and templates read them on
every page. The mapping file lists them under `shared`; each document names
the source that computes it:

```yaml
shared:
  lang:
    as: labels
    files:
      - 'EXT:my_components/Resources/Private/Language/locallang.xlf'
      - 'EXT:my_sitepackage/Resources/Private/Language/locallang.xlf'
```

The name (here `lang`) must be one the template set on the target declares as
shared data; letters, digits, `-` and `_` are allowed. A document is published
once per language of the site that the target receives, with the language's
locale, such as `de-DE`.
With `perLanguage: false` it is published once without a locale and applies
to every locale; it is then computed for the default language.

The source `labels` reads TYPO3 translation files (XLIFF) for the language,
using the source text where a translation is missing. With several files,
a later file overrides labels of the same id. Ids are split at dots into
nested objects, so `label.menu.open` becomes
`{"label": {"menu": {"open": "..."}}}`. An id that is also the start of
another id (`label.menu` and `label.menu.open`) is resolved as TYPO3 resolves
it: the later of the two replaces the earlier. The document is still
published; the command, the backend message and `fortlet:mapping:check` show
the conflict as a warning.
An installation adds a source by implementing
`Dwenzel\FortletPublisher\Shared\SharedSource` in an autoconfigured service;
its `name()` is the value of `as`. Its `document()` gets the target the
document is sent to (none when a mapping is checked), for file addresses.

Shared documents are not published with pages. They are published from the
console, after a deployment that changed translation files:

```bash
vendor/bin/typo3 fortlet:shared:publish <site> [<target>]
```

Without a target, all targets of the site are used. Each document and locale
is a request of its own; the command lists the results and ends with a
non-zero exit code if one of them failed. In the backend, the site's root page
offers the same action per permitted target: "Shared documents" in the header
bar and "Publish shared documents to <target>" in the context menu.

### Checking a mapping

Before a page is sent, its page type, item types and slots, and the types its
selections pick, are checked against the types the target defines; a page
using something the target does not define is not sent, and the message names
it. The console command checks a whole mapping file, and with a target also
all its types and slots:

```bash
vendor/bin/typo3 fortlet:mapping:check <site> [<target>]
```

For selections, the command checks every type they can pick: fixed types, the
`values` of a `map` the types come from, and the fallback. It also computes the
shared documents once, for the default language, and the menu lists of the
site's root page, so a missing translation file or an invalid list entry is
found before publishing. It ends with a non-zero exit code when it finds a
problem.

### Own page mapping

The page data comes from the service
`Dwenzel\FortletPublisher\Mapping\PageMapper`. An installation can replace it
by aliasing the interface in its `Services.yaml`:

```yaml
services:
  Dwenzel\FortletPublisher\Mapping\PageMapper:
    alias: MyVendor\MySitepackage\Fortlet\MyPageMapper
    public: true
```

`map()` gets the target the page is sent to (none when a mapping is checked),
since file addresses depend on it.

The files and file reference fields a page used are recorded only when its data
is mapped with the extension's converters: they report to the service
`Dwenzel\FortletPublisher\Mapping\FileUsageCollector`. An own mapper that
does not use them gives no files, so file changes do not mark its pages. It
can wrap its mapping in `FileUsageCollector::collect()` and report files and
fields itself with `file()` and `field()`, then pass the result as the
`files` of its `PageDocument`.

## Development

The tests and static analysis run with Composer:

```bash
composer install
composer test:unit
composer test:functional
composer phpstan
```

Functional tests use SQLite and need the `pdo_sqlite` PHP extension.

## License

GPL-2.0-or-later
