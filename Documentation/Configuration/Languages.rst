..  _languages:

=========
Languages
=========

By default a target receives the default language only. The site chooses with
`fortletLanguages` how targets receive other languages:

..  code-block:: yaml
    :caption: config/sites/example/config.yaml (excerpt)

    # default: each target lists its languages
    fortletLanguages: perTarget
    fortletTargets:
      - identifier: preview
        label: Preview
        baseUrl: 'https://preview.example.org'
        apiKey: '%env(FORTLET_PREVIEW_KEY)%'
        languages: [1]

With `fortletLanguages: all`, every target receives every enabled language of
the site, and targets must not list `languages`.

A language needs a base of one path segment on the domain of the default
language, such as `/de/`. Languages on other domains are not published.

..  _translation-pages:

Where translations appear on the target
=======================================

A page translation is published as a page of its own, with an id of its own.

*   The translation of the root page is the start page of the language. It is
    placed below the root page, with the path segment of the language as slug
    and the locale of the language.
*   Every other translation is placed below the translation of the nearest page
    above that has a publishable one in its language, otherwise below the start
    page of the language. Folders and spacers are skipped.
*   Its slug is the last segment of its own URL path.

When a translation between two others is missing, the lower one therefore moves
up on the target. Menus hide such a page, as TYPO3's menus of that language
would not reach it.

..  note::

    Two translations that move up to the same parent can have the same slug. The
    target then refuses the second, and the message names it. Rename one of the
    URL paths.

When a translation becomes publishable or stops being so, the published
translations below it whose place changes are queued for the targets that hold
them. They count as edited until the :ref:`scheduled command
<scheduled-command>` has sent them.

..  _translation-content:

Content of a translation
========================

The content follows the fallback type of the site language, as in the TYPO3
frontend:

`strict`
    The translations of the default elements, in the default order, and elements
    of the language without a default element. Untranslated elements are left
    out.

`fallback`
    As `strict`, with the untranslated default elements.

`free`
    The elements of the language alone, in their own order.

Elements of all languages appear in every language. A translated element has its
own file references.

Records the content refers to, for example through the converter `records` or as
independent items, are used in their translation. In a `strict` language a
record without translation is left out; otherwise the fallbacks of the site
language apply. Translated records are items of their own.

Links to pages lead to the page's translation or follow the fallbacks. In a
`strict` language a link to a page without translation has no address.
