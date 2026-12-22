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

..  _mapping-sections:

Sections of the file
====================

`pages`
    `default` and `types`, by the number of the page type, and
    :ref:`navigation`. A page type without an entry cannot be published if there
    is no `default`.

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
