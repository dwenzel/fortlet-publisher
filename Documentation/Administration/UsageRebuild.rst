..  _usage-rebuild:

==============================
Record the references of pages
==============================

The publisher records, per target, which independent items each published page
refers to. Items of `records` entries with :ref:`publish: withPages
<publishing-mode>` are removed from a target as soon as no recorded page there
refers to them.

Pages published before the extension recorded these references have none
recorded. Until every published page of a target has them, no item is removed
there because it is unused, and the :ref:`scheduled command
<scheduled-command>` says so in its report. Record them once per target after
the update:

..  code-block:: bash

    vendor/bin/typo3 fortlet:usage:rebuild [<site>] [<target>]

Without arguments, the command covers all targets of all sites; a target needs
its site. It maps every page published on a target as it would be sent now and
records the items the page refers to. Nothing is sent. The report gives, per
target, the number of pages read and of references recorded.

A published page that cannot be mapped any more, for example because it was
hidden since, keeps the references recorded for it, if any, and is named in a
warning. Publish or remove such pages.

Mapping takes about as long as publishing without sending: minutes for a few
thousand pages. Republishing all pages of a target records their references as
well.
