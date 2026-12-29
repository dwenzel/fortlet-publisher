..  _publish-module:

==================
The Publish module
==================

The module :guilabel:`Web > Publish` shows a whole branch of the page tree at
once: which pages are on each target, which were edited since, which failed,
and which are queued. From there you can publish the branch, remove it, or
publish only the pages in certain states.

Select a page in the page tree. The module shows it with its subpages as a tree,
like :guilabel:`Web > Info > Pagetree overview`:

*   :guilabel:`Depth below the page`: one to four levels, or all levels.
*   :guilabel:`Language`: the pages in the default language, or their
    translations in one language of the site.

Each row has the page icon of the page tree, with its overlays for hidden
pages, start and end times, pages hidden in menus and access restrictions.
Pointing at the icon shows the same information as text. Clicking the icon
opens the context menu of the page, as in the page tree overview of the Info
module, when you may edit the page. The title is plain text.

Some rows are dimmed. They are there so that the tree stays readable, have no
actions and are not counted:

*   Folders, spacers and links: they are never published, but the pages below
    them are. A folder with nothing listed below it is left out. Shortcuts are
    published as redirect pages and have rows of their own (see
    :ref:`shortcut-pages`).
*   In a language other than the default, pages without a translation in that
    language, when translated pages lie below them.
*   With a filter, the pages above the listed pages that do not match the
    filter themselves.

Pages you may not see are not shown. The tree shows at most 1,000 rows. A larger
tree stops there with a note; choose fewer levels, or a page further down in
the page tree, to see the rest. The counts and the actions still cover all
pages.

The table shows the target chosen under :guilabel:`Filter by target` (the
first target, unless you choose another). :guilabel:`Status` shows the same
state as the bar in the page tree (see :ref:`state`) as an icon; pointing at
the icon shows the state as text. :guilabel:`Published` shows the date and time
of the last publication there, and is empty when the page is not on the target.
To see another target, choose it and click :guilabel:`Show`. Above the table,
a card per target counts the listed pages in each state:

..  list-table::
    :header-rows: 1
    :widths: 25 20 55

    *   -   State
        -   Icon
        -   Meaning
    *   -   not published
        -   grey circle
        -   The page has not been published to the target, or was removed.
    *   -   published
        -   green circle with a check mark
        -   The target has the page as it is now.
    *   -   edited since publication
        -   yellow pencil on a page
        -   The page or its content was saved after its publication.
    *   -   failed
        -   red circle with an exclamation mark
        -   The last attempt failed; pointing at the icon gives the reason.
    *   -   queued
        -   blue arrow up (publish) or down (remove)
        -   A job will publish or remove the page with the next run.
    *   -   waiting for the start time
        -   blue clock
        -   The page will be published when its start time is reached.

A page is counted in one of the first four states, and in addition as queued or
waiting when it is; the icons for queued and waiting follow the state's icon.

Showing the list sends nothing to the targets. It goes by what this installation
has published, like the page tree.

Publish or remove one page
==========================

The last column has icon buttons for the target chosen under
:guilabel:`Filter by target` (the first target, unless you choose another).
Pointing at a button shows its text:

*   :guilabel:`Publish to …` for a page that is not on the target, was edited
    since, or failed. When the page cannot be published, for example because
    it is hidden or its end time has passed, the button is shown deactivated,
    and pointing at it gives the reason.
*   :guilabel:`Unpublish from …` for a page that is on the target, also when
    it is hidden now.

They act on that page alone, at once, as :guilabel:`Publish to …` and
:guilabel:`Remove from …` in the context menu do (see :ref:`publish-page`).
The module then shows a message and the same list again, at the same place.

:guilabel:`Unpublish from …` asks first. Removing a page in the default language
also removes its translations from the target. A target does not remove a page
whose subpages are still on it; the question says so, and you can use
:guilabel:`Remove with subpages` instead.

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
#.  Below it, check only the states you want, for example :guilabel:`edited since
    publication` and :guilabel:`failed`, and uncheck the others.
#.  Click :guilabel:`Show`. The table lists only these pages, with the pages
    above them dimmed.
#.  Click :guilabel:`Publish the listed pages` on the target's card. The button
    names how many pages the filter lists, also those beyond the 1,000 rows.

The dialog says how many pages the filter lists, and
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

..  _module-records:

Records of a page or folder
===========================

When the selected page or folder holds records that the site's mapping publishes
as items (see :ref:`independent-items`), the module lists them below the pages,
one table per kind of record. This works for ordinary pages as well as for
folders. Records of tables that the mapping does not name are not listed.

The heading of each table names the kind of record and its publishing mode
(see :ref:`publishing-mode`): :guilabel:`published on its own` or
:guilabel:`follows its pages`.

*   Only records in the default language are listed, ordered by their label,
    50 per page of the list. :guilabel:`Previous` and :guilabel:`Next` below the
    table show the others.
*   :guilabel:`Depth below the page` does not apply: the module lists only the
    records of the selected page or folder, not those of its subpages.
*   The filter applies as it does to pages. With a filter, a table without
    matching records is left out.
*   Records of tables you may not read are not listed.

Each row has the record's icon, which opens its context menu when you may edit
the record, its label, its state on the target of the filter, with the same
icons as pages, and the date and time of its last publication there.

:guilabel:`Usage on …` says on how many pages the record is used and how many of
them are published on the target, for example "used on 12 page(s), 9
published". Clicking it lists these pages, published ones first, with their
path and state; each title opens the page in this module. Pages you may not see
are only counted. How usage is determined is described in :ref:`record-usage`.

The last column has the actions for the record, on the target of the filter:

..  list-table::
    :header-rows: 1
    :widths: 30 70

    *   -   Publishing mode
        -   Actions
    *   -   published on its own
        -   :guilabel:`Publish to …` when the record is not on the target, was
            edited since, or failed; :guilabel:`Unpublish from …` when it is on
            the target. A record that cannot be published, for example because
            it is hidden, has the button deactivated, and pointing at it gives
            the reason.
    *   -   follows its pages
        -   :guilabel:`Update on …` only, and only when the record is on the
            target and was edited since. Otherwise the row has no action: such
            records are published and removed with the pages that use them.

The actions work at once, as the entries in the record's edit form do (see
:ref:`publish-records`). :guilabel:`Unpublish from …` asks first.

Publish the listed records
--------------------------

When the list contains records that are published on their own, the card of the
filter's target has :guilabel:`Publish the listed records`, with the number of
these records the filter lists on all pages of the list. Records that follow
their pages are not included.

The dialog says how many of them cannot be published and why, for example
because they are hidden. :guilabel:`Queue` adds one job with the others. The
records are read again when you confirm. The toolbar item shows the job as
"Publish 38 records of …".

Who may use the module
======================

The module is available to admins, and to editors whose backend group grants
access to :guilabel:`Web > Publish` (see :ref:`permissions`). It shows only the
targets you may publish to.
