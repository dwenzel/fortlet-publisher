..  _publish-module:

==================
The Publish module
==================

The module :guilabel:`Web > Publish` shows a whole branch of the page tree at
once: which pages are on each target, which were edited since, which failed,
and which are queued. From there you can publish the branch, remove it, or
publish only the pages in certain states.

Select a page in the page tree. The module lists it with its subpages:

*   :guilabel:`Depth below the page`: one to four levels, or all levels.
*   :guilabel:`Language`: the pages in the default language, or their
    translations in one language of the site. Pages without a translation in
    that language are not listed then.

Folders, spacers, shortcuts and links are never published, so they are not
listed; the pages below them are. Pages you may not see are not listed.

The table has a column for each target you may publish to. It shows the same
state as the bar in the page tree (see :ref:`state`), and when the page was last
published there. Above the table, a card per target counts the listed pages in
each state:

..  list-table::
    :header-rows: 1
    :widths: 30 70

    *   -   State
        -   Meaning
    *   -   not published
        -   The page has not been published to the target, or was removed.
    *   -   published
        -   The target has the page as it is now.
    *   -   edited since publication
        -   The page or its content was saved after its publication.
    *   -   failed
        -   The last attempt failed; the table gives the reason.
    *   -   queued
        -   A job will publish or remove the page with the next run.
    *   -   waiting for the start time
        -   The page will be published when its start time is reached.

A page is counted in one of the first four states, and in addition as queued or
waiting when it is.

Showing the list sends nothing to the targets. It goes by what this installation
has published, like the page tree.

Publish or remove the branch
============================

Each target's card has :guilabel:`Publish with subpages` and
:guilabel:`Remove with subpages`. They open the same dialog as the context menu
(see :ref:`publish-subpages`), with the depth of the list chosen.

Publish only some pages
=======================

To publish only the pages in certain states, for example everything edited or
failed on Production:

#.  Choose the target under :guilabel:`Filter by target`.
#.  Check only the states you want, for example :guilabel:`edited since
    publication` and :guilabel:`failed`, and uncheck the others.
#.  Click :guilabel:`Show`. The table lists only these pages.
#.  Click :guilabel:`Publish the listed pages` on the target's card.

The dialog says how many pages the filter lists, on all pages of the table, and
how many of them cannot be published and why, for example because they are
hidden. As with subpages, it names the pages above that are not on the target
and can include them. :guilabel:`Queue` adds one job with exactly these pages;
the other pages of the branch are not sent. The pages are read again when you
confirm, so a page published by someone else in the meantime is not queued.

The toolbar item :guilabel:`Fortlet publishing jobs` shows such a job as
"Publish 6 chosen pages below …".

The filter stays while you select other pages in the tree. At first all states
are checked and the list shows every page; check all states again to list all
pages.

While pages of the list are queued, the module reloads the list when the job has
been sent.

Who may use the module
======================

The module is available to admins, and to editors whose backend group grants
access to :guilabel:`Web > Publish` (see :ref:`permissions`). It shows only the
targets you may publish to.
