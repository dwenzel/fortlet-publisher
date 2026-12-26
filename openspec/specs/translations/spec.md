# translations Specification

## Purpose

Defines how page translations are published: which translations can be published, their place in the branch of their language on the target, their content, items, links and menus in the language, the places that change when translations above them change, and how the backend, the status and scheduled runs cover them.

## Requirements

### Requirement: Publishable translations
A page translation SHALL be publishable to a target only if its language is a language of that target, the translation is live, not hidden, not deleted and inside its time window, and its default-language page is publishable. A translation whose default-language page is not publishable SHALL be reported as not publishable with the reason of the default page.

#### Scenario: Translation of a published page
- **GIVEN** the target publishes English, and the visible page "Team" has a visible English translation
- **WHEN** the translation is mapped
- **THEN** a page document is produced, with the id derived from the translation's own uid

#### Scenario: Language the target does not publish
- **GIVEN** the target publishes only the default language
- **WHEN** the English translation of "Team" is mapped for that target
- **THEN** the mapping reports that the target does not publish this language, and nothing is sent

#### Scenario: Hidden default page
- **GIVEN** the default page "Archive" is hidden and its English translation is visible
- **WHEN** the translation is mapped
- **THEN** the mapping reports that the page "Archive" is hidden, and nothing is sent

### Requirement: Start page of a language
The translation of the site's root page SHALL be published as the start page of its language: a page below the target's root page, with the last segment of the language's base as slug, the language's locale, and the navigation values section and hidden, so that menus of the language begin there and menus of the default language leave it out. A language whose base has no own path segment SHALL NOT be publishable, and the mapping SHALL say so.

#### Scenario: English start page
- **GIVEN** the site language English with the base `/en/` and the locale `en_US.UTF-8`, and the English translation "Home" of the root page
- **WHEN** the translation is mapped
- **THEN** the document has the slug `en`, the locale `en-US`, as parent the id of the root page, and the navigation values section and hidden

#### Scenario: Language on its own domain
- **GIVEN** a site language whose base is `https://example.fr/`
- **WHEN** a page in that language is mapped
- **THEN** the mapping reports that the language has no path of its own on the target, and nothing is sent

#### Scenario: Root page without translation
- **GIVEN** the root page has no English translation
- **WHEN** an English page translation is mapped
- **THEN** the mapping reports that the start page of the language is missing, and nothing is sent

### Requirement: Place of a translation
A page translation other than the start page SHALL have as parent the translation, in the same language, of the nearest page above its default page that has a publishable translation in that language, folders and spacers skipped; if there is none, the start page of its language. Its slug SHALL be the last segment of the translation's own URL path. The place SHALL depend on the pages of the CMS only, not on what the target holds.

#### Scenario: Parent with a translation
- **GIVEN** the page "Team" below "About", both with English translations "Team" (`/en/about/our-team`) and "About"
- **WHEN** the English "Team" is mapped
- **THEN** its parent is the id of the English "About" and its slug is `our-team`

#### Scenario: Parent without a translation
- **GIVEN** the page "Press area" below "Infocenter", and only "Press area" has an English translation
- **WHEN** the English "Press area" is mapped
- **THEN** its parent is the id of the English start page

#### Scenario: Parent translation not yet on the target
- **GIVEN** the English "About" is publishable but not published to the target
- **WHEN** the English "Team" is published
- **THEN** its parent is still the English "About", the target refuses the page because its parent is not stored there, and the editor sees the target's message, as for default-language pages

### Requirement: Places that change
When a page translation becomes publishable or stops being publishable (created, shown, hidden, deleted, moved, or its default page changes so), the translations below it in the same language that are published to a target and whose parent changes SHALL be queued for publishing again to that target. Until they are sent, their status SHALL show them as edited.

#### Scenario: Ancestor translated later
- **GIVEN** the English "Press area" is published below the English start page, and "Infocenter" above it gets an English translation that is published
- **WHEN** the change is saved
- **THEN** the English "Press area" is queued, shown as edited, and published again with the English "Infocenter" as parent

#### Scenario: Ancestor translation hidden
- **GIVEN** the English "Team" is published below the English "About"
- **WHEN** the English "About" is hidden
- **THEN** the English "Team" is queued and published again below the English start page, and the English "About" stays on the target until the editor unpublishes it, as for default-language pages

#### Scenario: Translation that cannot be published any more
- **GIVEN** the English "Team" is published
- **WHEN** the German "About" above it is hidden
- **THEN** the English "Team" is not queued, as it cannot be published; the editor unpublishes it

### Requirement: Content of a translation
A page translation SHALL carry the content elements of its page in its language, chosen and ordered as TYPO3 does for the fallback type of the site language, children of containers included. Each element SHALL be mapped from its record in that language.

#### Scenario: Strict language
- **GIVEN** the German elements "Intro", "Facts" and "Contact" on a page, English translations of "Intro" and "Contact", and the English-only element "Note" after them
- **WHEN** the English translation of the page is mapped in a `strict` language
- **THEN** its content is the English "Intro", "Contact" and "Note", in this order, and "Facts" is left out

#### Scenario: Fallback language
- **GIVEN** the same page, and English has the fallback type `fallback` with the fallback to the default language
- **WHEN** the English translation of the page is mapped
- **THEN** its content is the English "Intro", the German "Facts", the English "Contact" and "Note"

#### Scenario: Free language
- **GIVEN** English has the fallback type `free`
- **WHEN** the English translation of the page is mapped
- **THEN** its content is the English elements of the page in their own order, translations or not

#### Scenario: Container with translated children
- **GIVEN** a translated container whose English children point to the default-language container
- **WHEN** the English page is mapped
- **THEN** the English container holds the English children in the default order

#### Scenario: Files of the translation
- **GIVEN** the English "Contact" has an image of its own
- **WHEN** the English page is mapped
- **THEN** the English "Contact" carries its own image, not the image of the German one

### Requirement: Items in a language
A translated record mapped as an independent item SHALL be published as its own item, with the id derived from its own uid. A page in a language SHALL refer to the version of the related record in that language, following the fallbacks of the site language as the option `translated` of `ids` does; a record without such a version SHALL be left out of the slot.

#### Scenario: Translated contact
- **GIVEN** an English element refers to the contact "Jane Doe", which has an English translation
- **WHEN** the English page is published
- **THEN** the slot refers to the item of the English translation, and that item is sent with the page if the target lacks it

#### Scenario: Contact without translation in a strict language
- **GIVEN** an English element in a `strict` language refers to a contact without English translation
- **WHEN** the English page is mapped
- **THEN** the contact is left out of the slot

### Requirement: Links in a language
A link to a page in a record of a language other than the default SHALL give the path of the page's version in that language on the target. If the page has no publishable version in that language, a `strict` language SHALL give no address, and other fallback types SHALL give the path of the version in the first fallback language that has one. Menu lists of a page in a language SHALL list the versions of their pages in that language by the same rule.

#### Scenario: Link to a translated page
- **GIVEN** an English element links to the page "Team", whose English translation is placed at `/en/about/our-team`
- **WHEN** the element is mapped
- **THEN** the link has the address `/en/about/our-team`

#### Scenario: Link to an untranslated page in a strict language
- **WHEN** an English element in a `strict` language links to a page without English translation
- **THEN** the link gives no address, and the text is kept as the converter keeps it for links without address

#### Scenario: Footer menu in English
- **GIVEN** the footer folder holds "Imprint" with an English translation and "Jobs" without
- **WHEN** an English page is mapped in a `strict` language
- **THEN** its footer list holds the English "Imprint" only

### Requirement: Publishing translations from the backend
The Publish and Unpublish buttons SHALL act on a page translation in its edit form and in the language view of the page module, with the translation's state per target. Publishing or removing with subpages SHALL cover the pages of the language the editor acts on. Removing a default-language page from a target SHALL also remove its translations from that target.

#### Scenario: Language view
- **GIVEN** the editor shows the page "Team" in English in the page module
- **WHEN** the editor chooses Publish to "Preview"
- **THEN** the English translation of "Team" is published to "Preview"

#### Scenario: Subpages of a translation
- **WHEN** the editor publishes the English "About" with subpages
- **THEN** the English translations of the pages below "About" are queued

#### Scenario: Removing the default page
- **GIVEN** the German and the English "Team" are published to "Preview"
- **WHEN** the editor unpublishes the German "Team" from "Preview"
- **THEN** both are removed from "Preview"

### Requirement: Publishing a page with its translations
The buttons and the context menu of a default-language page SHALL offer the entry "with translations" for each target that receives a language the page has a translation in; it SHALL publish the page and those translations in one request, and name the translations that cannot be published.

#### Scenario: With translations
- **GIVEN** "Team" has English and French translations and "Preview" publishes German and English
- **WHEN** the editor chooses "Preview, with translations" on the German "Team"
- **THEN** the German and the English "Team" are published, and the French is not

### Requirement: Scheduled runs and status cover translations
The scheduled run SHALL publish and remove translations at their start and end times, and those of their default pages, as it does for default-language pages, and the status SHALL count a translation as edited when it, its content in its language, or its default page changes after its publication.

#### Scenario: End time of the default page
- **GIVEN** the published German page "Offer" ends at noon, and its English translation is published
- **WHEN** the scheduled run passes noon
- **THEN** both the German and the English "Offer" are removed from the target

### Requirement: Original of a translation
A published page translation SHALL carry `translationOf`, the Fortlet id of its default-language page, derived as the id of that page. The start page of a language SHALL name the site's root page. A page in the default language SHALL NOT carry `translationOf`. All translations of a page SHALL name the same page, also when a translation was made from another translation.

#### Scenario: Translation of a page
- **GIVEN** the target publishes English, and the page "Team" has an English translation
- **WHEN** the translation is mapped
- **THEN** its document carries `translationOf` with the id of the page "Team"

#### Scenario: Start page of a language
- **WHEN** the English translation of the site's root page is mapped
- **THEN** its document carries `translationOf` with the id of the root page

#### Scenario: Page in the default language
- **WHEN** the page "Team" is mapped
- **THEN** its document carries no `translationOf`

#### Scenario: Translation of a translation
- **GIVEN** the French translation of "Team" was made from its English translation
- **WHEN** the French translation is mapped
- **THEN** its `translationOf` names the page "Team", not the English translation
