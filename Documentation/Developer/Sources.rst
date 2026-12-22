..  _own-sources:

===========
Add sources
===========

..  _own-menu-source:

Menu lists
==========

A source of :ref:`menu lists <menu-lists>` implements
:php:`\Dwenzel\FortletPublisher\Menu\MenuListSource`:

:php:`configure()`
    Reads and checks the options of a list. Problems are reported to the
    :php:`MenuListOptions` with their location.

:php:`list()`
    Returns the entries for a page, or :php:`null` if the page carries no list
    of this name. An entry is an array with either `page` (a Fortlet id) and
    optionally `title`, or `url` and `title`; both may have `values`.

The entries are checked before the page is sent.

..  _own-shared-source:

Shared documents
================

A source of :ref:`shared documents <shared-documents>` implements
:php:`\Dwenzel\FortletPublisher\Shared\SharedSource`:

:php:`validate()`
    Returns the problems with the options of a document, each as a sentence.

:php:`document()`
    Returns a :php:`SharedDocument` for a site and language. It gets the target
    the document is sent to, since file addresses depend on it, and no target
    when a mapping file is checked. It throws a :php:`SharedDocumentProblem`
    when the document cannot be computed.
