..  _selections:

==============
Lists of pages
==============

Lists such as the latest news are not published as entries. The content element
publishes a *selection*, and Fortlet picks the pages each time it delivers the
page. The list stays current without being published again, and shows the pages
that are published on the target.

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    content:
      types:
        teaser_list:
          type: teaser-list
          data:
            entries:
              as: selection
              pick: pages
              types: { value: news }
              filter:
                - property: categories
                  in: { field: categories, as: ids }
              order:
                - { property: sortDate, direction: desc }
              limit: 6

The picked pages need the properties the list filters and orders by:

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    pages:
      types:
        '300':
          type: news
          data:
            sortDate: { field: lastUpdated, as: date, format: date }
            categories: { field: categories, as: ids }

A category has the same id in both places, so `in` matches the pages with any of
the selected categories.

..  _selection-options:

Options
=======

..  confval:: pick
    :name: selection-pick
    :type: `pages` or `items`
    :required: true

    What the list holds.

..  confval:: types
    :name: selection-types
    :type: value or list
    :required: true, unless `ids` is given

    The Fortlet types to pick. Several types need a Fortlet server that accepts
    a list of types.

..  confval:: filter
    :name: selection-filter
    :type: list

    Conditions, each with a `property` of the picked content and one of
    `equals`, `in`, `from` or `to`.

..  confval:: order
    :name: selection-order
    :type: list

    Properties to order by, each with a `direction` of `asc` or `desc`.

..  confval:: limit
    :name: selection-limit
    :type: integer

    The most entries to show.

..  confval:: offset
    :name: selection-offset
    :type: integer

    The number of entries to skip.

..  confval:: below
    :name: selection-below
    :type: id of a page

    Restricts the list to a page and its subtree. Of several starting points,
    the first is used.

..  confval:: ids
    :name: selection-ids
    :type: list of ids

    Entries picked by hand, see :ref:`picked-entries`.

The server leaves out the page that shows the list and keeps to its language.

..  _selection-values:

Values from the content element
===============================

`types`, `limit`, `offset`, `below`, `ids` and the value of a filter are fixed
values or are computed from the element like any property. A text names a field,
so a fixed type is written `{ value: news }`. Each may have a fallback,
`otherwise`, used when its value is empty:

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    entries:
      as: selection
      pick: pages
      types:
        field: pi_flexform
        as: flexform
        path: settings.pageTypes
        convert: { as: map, list: true, values: { 300: news, 302: event } }
        otherwise: [news, event]
      limit:
        field: pi_flexform
        as: flexform
        path: settings.maxItems
        convert: integer
        otherwise: 6
      below:
        field: pi_flexform
        as: flexform
        path: settings.startingpoint
        convert: { as: id, table: pages }

Without a fallback, an empty setting does not restrict the list. Without types,
the whole property is left out.

..  _picked-entries:

Entries picked by hand
======================

Pages or items that editors pick in a relation field, in their own order, are
selections with `ids`:

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    entries:
      as: selection
      pick: pages
      ids: { field: selected_pages, as: ids, translated: true }
      limit: 6

*   The pages are referenced, not copied. A picked page that is published again
    shows its new state in the list.
*   `types` is optional. `filter`, `order` and `below` are not allowed.
*   When nothing is picked, or every picked record is hidden, the whole property
    is left out.
*   `translated: true` gives the ids of the picked records in the language of
    the element. A record without a translation follows the fallbacks of the
    site language; in a `strict` language it is left out.
*   The target skips ids it does not hold, and never picks the page that shows
    the list.

This needs a Fortlet server that accepts selections with `ids`.
