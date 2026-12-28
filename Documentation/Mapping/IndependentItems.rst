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
        publish: withPages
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

..  _publishing-mode:

Publishing mode
===============

The option `publish` of a `records` entry chooses how its items come and go on a
target:

`withPages`
    The item follows the pages. It is sent with the published pages that refer
    to it, and it is removed from a target as soon as no published page there
    refers to it any more. Editors can update an item that was edited since its
    publication, but they do not publish or remove it on its own. Use it for
    records that exist only to be shown on pages, such as contacts. A target
    then holds no more of them than the site shows.

`own`
    The item has a lifecycle of its own, as a page does. Editors publish and
    remove it, alone or with all records of a page or folder in the
    :ref:`module <publish-module>`. A page that refers to it still sends it when the
    target lacks it or holds an older version, so that no page refers to an item
    the target does not hold. It stays on the target when no page refers to it.
    Use it for records that lists or views on the target select by query, such
    as events or jobs.

Without the option, an entry is published in the mode `own`, which is how
records were published before the option existed. The
:ref:`mapping check <mapping-check>` names every entry without the option, so
that each installation makes the choice.

..  important::

    Before the first entry is switched to `withPages`, record the references of
    the pages already published, see :ref:`usage-rebuild`. Switching an entry
    from `own` to `withPages` removes its unused items at the next job or
    scheduled run. The usage counts in the :ref:`module <publish-module>` show which
    items those are beforehand.

..  _items-sent:

When items are sent
===================

Publishing a page sends, in the same request and before the page, the items it
refers to that are missing on the target, that changed since their last
publication there, or whose last attempt failed. An item that is rejected is
reported but does not fail the page.

Items of `own` entries can also be published on their own, see
:ref:`publish-records`. The :ref:`scheduled command <scheduled-command>` removes
the items of records that no longer exist or are no longer visible.

..  _items-removed:

When items are removed
======================

The publisher records, per target, which items each published page refers to.
For entries with `publish: withPages`, a job that publishes or removes pages
removes, after its pages, the items those pages referred to before and that no
published page on the target refers to any more. An item that a later page of
the same job refers to again stays. The scheduled command removes the unused
items that jobs left, see :ref:`scheduled-run`.

Items of `own` entries are never removed because they are unused. Removing an
item removes it from the pages that refer to it on the target.
