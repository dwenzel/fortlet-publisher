..  _independent-items:

=================
Independent items
=================

Records that appear on many pages, such as contacts, can be published once. The
section `records` maps the records of a table to an item type. A relation slot
with `independent: true` then refers to these items instead of embedding a copy:

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    content:
      types:
        contact_list:
          type: contact-list
          data:
            headline: header
          slots:
            # a relation field to tt_address
            contacts: { relation: tx_contacts, independent: true }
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

*   A record has the same item wherever it appears. Its type and data come only
    from the entry of its table, so an independent slot takes no other options
    than `relation` and `independent`.
*   Slots inside a `records` entry may embed related records, but not refer to
    independent items.
*   Related records that are hidden, deleted, outside their time window,
    restricted to user groups, or of a table without an entry are left out.
*   Email addresses are sent as plain text. Fortlet can protect them when it
    renders the page.

..  _items-sent:

When items are sent
===================

Publishing a page sends, in the same request and before the page, the items it
refers to that are missing on the target, that changed since their last
publication there, or whose last attempt failed. An item that is rejected is
reported but does not fail the page.

Items can also be published on their own, see :ref:`publish-records`. The
:ref:`scheduled command <scheduled-command>` removes the items of records that
no longer exist or are no longer visible.
