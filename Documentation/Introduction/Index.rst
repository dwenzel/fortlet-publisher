..  _introduction:

============
Introduction
============

..  _what-it-does:

What does it do?
================

Fortlet Publisher sends content from TYPO3 to a Fortlet server. Editors keep
working in the TYPO3 backend; visitors get the website from Fortlet.

*   Pages are published one at a time, with their translations, or with their
    subpages, from the page tree, the edit form, the page module and the list
    module.
*   A mapping file per site says which page types, content elements and fields
    become which types and properties of the Fortlet template set. The
    published data holds no HTML layout and no TYPO3 internals such as table
    names or uids.
*   Records that appear on many pages, such as contacts, can be published once
    and referred to by pages.
*   A site can have several targets, for example preview and production, each
    with its own address, API key, languages and way of receiving files.
*   The backend shows for each page whether it is published on a target and
    whether it was edited since.
*   A console command publishes and removes pages when their start and end times
    are reached, and sends larger jobs in batches.

..  note::

    The extension is in an early stage of development. Options and extension
    points may still change.

..  _about-fortlet:

What is Fortlet?
================

Fortlet is a server that delivers websites from published data. It runs
separately from the CMS, as one Node.js process with an SQLite database, and
answers visitors even when the CMS is not reachable.

It has two sources: a content source such as TYPO3 publishes data, and a
frontend project provides a *template set* with templates and type definitions.

..  code-block:: text
    :caption: How TYPO3, the frontend project and Fortlet work together

    TYPO3 with Fortlet Publisher  --- data ------>  +---------+
                                                    | Fortlet |  --->  visitor
    Frontend project              --- templates ->  +---------+

In short, Fortlet

*   stores pages, items (pieces of content) and shared documents such as
    interface labels, and checks them against the type definitions of the
    template set;
*   renders pages with the templates of the set and delivers them as HTML or
    JSON;
*   composes menus and lists of pages at delivery, so that they are current
    without being published again;
*   stores uploaded files under the digest of their content and delivers them;
*   can keep rendered pages in a page cache;
*   can pass requests on to endpoints of other systems.

Fortlet does not know TYPO3, and TYPO3 does not need to know the templates. The
type names of the template set are the contract between the two, and the
:ref:`mapping file <mapping>` is where they meet.

..  _fortlet-links:

More about Fortlet
------------------

*   `Fortlet documentation <https://dwenzel.github.io/fe-server/>`__, with
    pages for operators, template set authors and publisher authors
*   `Content model <https://dwenzel.github.io/fe-server/content-model>`__: the
    terms page, item, slot, selection and shared document
*   `Fortlet source code <https://github.com/dwenzel/fe-server>`__

..  _terms:

Terms
=====

..  _term-target:

Target
    A Fortlet server a site publishes to, such as *preview* or *production*.

..  _term-item:

Item
    A piece of content on a page. Content elements become items. An
    *independent item* is stored once and used by any number of pages.

..  _term-slot:

Slot
    A named place for items in a page or in another item. Columns of a page
    become slots.

..  _term-mapping:

Mapping file
    A YAML file of the installation that assigns types, slots and properties to
    page types, content elements and records.

..  _help:

Help and contributions
======================

Please report problems and suggestions in the `issue tracker
<https://github.com/dwenzel/fortlet-publisher/issues>`__.
