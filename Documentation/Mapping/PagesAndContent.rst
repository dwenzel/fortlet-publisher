..  _pages-content:

=================
Pages and content
=================

Every page is sent with its structure: id, parent, name, slug (the last segment
of the URL path), root flag, title and description, and on the root page the
locale of the default language. The mapping file adds a page type, data, and
slots that hold the content elements as items.

..  code-block:: yaml
    :caption: EXT:my_sitepackage/Configuration/Fortlet/mapping.yaml

    pages:
      # page types without an entry of their own
      default:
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
            # short for { field: header, as: text }
            headline: header
            body: { field: bodytext, as: richtext }
            more: { field: header_link, as: link }

The keys of the file, such as `120` or `bodytext`, are names of this
installation. They are not part of the published data.

The names of data properties, slots and menu lists, such as `headline` or
`main`, are sent as keys of JSON objects. They must not be whole numbers such as
`0` or `2024`; a name like `col1` or `07` is fine.

..  _mapping-sections:

Sections of the file
====================

`pages`
    `default` and `types`, by the number of the page type,
    :ref:`single <single-pages>` for single pages, and :ref:`navigation`. A
    page type without an entry cannot be published if there is no `default`.

`content`
    `types`, by the content type (`CType`). Content elements of a type without
    an entry are left out.

`records`
    :ref:`independent-items`, by table name.

`shared`
    :ref:`shared-documents`, by name.

An entry for a page type, content type or table has these options:

..  confval:: type
    :name: mapping-type
    :type: string
    :required: true

    The type name of the template set.

..  confval:: data
    :name: mapping-data
    :type: map of properties

    The properties of the page or item. Each is a field name, or a map with
    `field`, the converter `as` and its options. See :ref:`converters`. A
    property without a value is left out.

..  confval:: slots
    :name: mapping-slots
    :type: map of slots

    The named places for items, see below.

..  confval:: cache
    :name: mapping-cache
    :type: map with `maxAge`

    Entries of `pages` only: how long browsers may keep the pages, in seconds
    from `0` to `31536000`, for example `cache: { maxAge: 3600 }`. See
    :ref:`page-lifetimes`.

..  _page-lifetimes:

Lifetimes in browsers
=====================

Fortlet (0.13.0 and later) tells browsers how long they may keep a page. Without
a lifetime it sends the default of its operator, which is "ask again on every
visit" unless configured. A page gets a lifetime

#.  from its own cache lifetime (:guilabel:`Cache Lifetime` in the page
    properties), if set;
#.  else from `cache` of its entry in `pages.single` or `pages.types`;
#.  else from `cache` of `pages.default`.

Otherwise it is sent without one. `maxAge: 0` makes browsers ask on every
visit, also when the operator configured a longer default: use it for pages
that must change at once, such as overviews and pages whose lists, selections
or plugins change without the page being published. A shortcut has only its
own cache lifetime.

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    pages:
      default:
        type: page
        cache: { maxAge: 3600 }
      single:
        news:
          setting: news.overviewPage
          type: news-overview
          cache: { maxAge: 0 }

..  important::

    A visitor who holds a page keeps that copy until its lifetime ends, also
    after the page is published again; the server cannot recall it. The copy
    includes everything rendered into the page, such as menus, header and
    footer. Choose lifetimes by how soon a change must reach every visitor.

A changed lifetime reaches the target with the next publication of the page.
A change in the mapping file does not mark pages as edited: publish the pages
concerned again, for example with their subpages from the root page. A target
with :confval:`pageLifetimes: false <target-pageLifetimes>` receives no
lifetimes, and a target older than Fortlet 0.13.0 needs it.

..  _single-pages:

Single pages
============

Some pages have a role of their own but no page type of their own, such as a
search page or a contact page. An entry of `pages.single` gives one such page a
type, data and slots, in the form of an entry of `types`. It names the page in
one of two ways:

`setting`
    A site setting that holds the page id, such as `search.pageId`. The id
    stays in the site's configuration.

`page`
    The page id.

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    pages:
      single:
        search:
          setting: search.pageId
          type: search-results
          slots:
            main: { column: 0 }

The entry applies to the page and its translations, before the entry of the
page type and `default`, also for `cache`. Its name, here `search`, is a name of this
installation; it appears in messages.

An entry whose setting is not set, or names no page of the site, applies to no
page, so one mapping file can serve sites without such a page. If two entries
name the same page, the first one in the file applies. The
:ref:`check <mapping-check>` reports both cases.

If the setting changes, the next publication of the page sends the type of the
entry or, without it, the type of its page type.

..  _slots:

Slots
=====

A slot of a page is fed from a column. A slot of a content element is fed from
elements that name it as parent, or from the records of a relation field:

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    content:
      types:
        # a grid or container element
        two_columns:
          type: columns
          slots:
            left: { parentField: grid_parent, column: 201 }
            right: { parentField: grid_parent, column: 202 }
        # inline child records
        accordion:
          type: accordion
          slots:
            panels:
              relation: panels
              type: panel
              data:
                title: title
                body: { field: body, as: richtext }

`column`
    The column the elements are in. Optional together with `parentField`.

`parentField`
    The field in which nested elements name this element.

`relation`
    A relation field of this element. The related records are mapped with the
    `type`, `data` and `slots` of the slot, or referred to as
    :ref:`independent items <independent-items>`.

Elements and records are sent in their order. Elements in a column that feeds no
slot are left out.

..  _include:

Elements that include others
============================

An element can be replaced by the elements it refers to, for example
:guilabel:`Insert records`:

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    content:
      types:
        shortcut:
          include: records

The same element can be included on several pages. The included copies get ids
of their own.
