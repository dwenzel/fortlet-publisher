## Context

`StructurePageMapper` maps a page translation in `translation()`: it reads the translation row, checks its default page (`l10n_parent`) with `map()`, and builds a document with the translation's own id (`IdGenerator::forUid(namespace, 'pages', uid)`), its slug and parent in the branch of the language, and, for the start page of a language, its locale. The default page's uid and the namespace are at hand there.

The target's contract (page property `translationOf`) asks for the id of the page this page translates, usually the page in the default language. All translations of a group name the same page, the target does not require that page to be stored yet, and a page cannot name itself.

## Goals / Non-Goals

**Goals:**
- Every published translation names its default-language page, so that targets can build translation groups and language menus.

**Non-Goals:**
- Language menus in a template set or in a project's mapping. They are the template set's part.
- Translations of items (records). Items have no translation groups in the contract.
- Republishing translations that are already on a target. That is left to the editors or the administrator; the documentation says how.

## Decisions

- **The id of the default page, not of the translation's `l10n_source`.** TYPO3 can translate a translation (`l10n_source` names the page the text was taken from), but `l10n_parent` always names the default page. The contract wants all translations of a group to name the same page, so the default page is the right one. A workspace version of a translation keeps `l10n_parent` of the live default page, so the id is the live default page's id, as for every id.
- **Always sent for translations, also for the start page of a language.** The start page of a language translates the site's root page, and a language menu on the start page should offer the start pages of the other languages. Sending the property in every case keeps the document simple and the result the same on every target.
- **No check that the default page is on the target.** The target accepts a translation whose original is not stored yet. The publisher already requires the default page to be publishable, which is enough.
- **No change of state for translations already published.** The checksum of a translation changes when it is published again, but nothing marks it as edited. Marking all translations as edited would make the page tree misleading for a property editors cannot change. The administrator documentation tells how to publish them again: with subpages from the start page of each language, or by the queue.

## Risks / Trade-offs

- [A target whose server predates the property] → It does not check top-level page properties it does not know and stores the page; its language menus do not exist anyway.
- [Translations already on a target stay without the property until published again] → Documented. Language menus list only the pages that have it, so they fill as translations are published again.
