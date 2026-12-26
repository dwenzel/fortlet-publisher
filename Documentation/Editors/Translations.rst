..  _publish-translations:

============
Translations
============

A page translation is published separately from its default page, to the targets
that receive its language.

*   In the edit form of a translation, and in the page module when it shows a
    single language, the buttons in the header bar act on the translation.
*   For a page in the default language, :guilabel:`… with translations`
    publishes the page and its translations in one step.
*   *With subpages* on a translation covers the translations of the pages below
    in the same language.

..  figure:: /Images/PublishTranslation.png
    :alt: Page module showing the German translation "Produkte"; the Publish
        menu offers only the target Preview, alone and with subpages
    :width: 900px
    :zoom: lightbox

    Only targets that receive the language are offered. Here, only the
    preview receives German.

A translation can be published when its default page can be, and when the
translation itself is visible and inside its start and end time. Publish the
translation of the site's root page first: it is the start page of the language.

Removing a page in the default language from a target also removes its
translations there.

Each translation names its page in the default language. The target groups the
page with its translations, so that a language menu of the template set can
offer the same page in the other languages. A translation joins its group when
it is published, even before its default page is.

..  _translations-language-menus:

Translations published before language menus
============================================

Translations published by versions up to 0.1.1 do not name their default page,
so language menus leave them out. Their state does not
change, because nothing was edited. Publish them again once, for example with
:guilabel:`Publish with subpages` on the start page of each language.
