..  _mapping-check:

====================
Check a mapping file
====================

..  code-block:: bash

    vendor/bin/typo3 fortlet:mapping:check <site> [<target>]

The command reports every problem with its location in the file. With a target,
it also checks that the template set there defines all page types, item types
and slots of the file, including the types selections can pick.

It computes the shared documents once for the default language, and the menu
lists of the site's root page. A missing translation file or an invalid list
entry is therefore found before publishing.

Entries of :ref:`pages.single <single-pages>` that name no page of the site, or
the same page as an earlier entry, are reported as warnings. They do not change
the exit code.

Entries of `records` without the option :ref:`publish <publishing-mode>` are
named in a note: their records are published in the mode `own`. The note does
not change the exit code either. A value other than `withPages` or `own` is a
problem.

The command ends with a non-zero exit code when it finds a problem, so it can be
used in a deployment.

..  _mapping-check-publishing:

Checks while publishing
=======================

If the mapping file is missing or invalid, the pages of the site cannot be
published. The message names the file and the location of the first problem.

Before a page is sent, its types and slots are compared with those the target
defines. A page that uses something the target does not define is not sent, and
the message names it.
