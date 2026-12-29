..  _publish-page:

=========================
Publish and remove a page
=========================

..  _publish-page-tree:

From the page tree
==================

Open the context menu of a page and choose :guilabel:`Publish`. For every target
you may publish to, there is an entry :guilabel:`Publish to …` and an entry
:guilabel:`Remove from …`.

..  figure:: /Images/ContextMenu.png
    :alt: Context menu of the page "Services" with the submenu "Publish":
        publish and remove, each alone and with subpages, for the targets
        Preview and Production
    :width: 605px
    :zoom: lightbox

    The submenu lists the actions for each target.

Each of these entries affects only this page, not its subpages. A notification
reports the result. If the target rejects the page, its reasons are shown.

..  _publish-header:

From the header bar
===================

The edit form of a page, the page module (*Layout* in TYPO3 14) and the list
module (*Records* in TYPO3 14) have two buttons in the header bar. In the edit
form they act on the edited page, in the modules on the page selected in the
page tree.

:guilabel:`Publish`
    Lists the targets, each with the state of the page there. The button is
    missing for pages that cannot be published.

:guilabel:`Unpublish`
    Lists the targets the page is published on or waits on. It is also shown
    for a page that can no longer be published, for example after it was
    hidden.

..  figure:: /Images/PublishButton.png
    :alt: Open Publish menu of a page: Preview (edited since publication),
        Production (not published), and both targets with subpages
    :width: 900px
    :zoom: lightbox

    The menu names the state of the page on each target.

In the edit form, save the page first. A page with unsaved changes is not
published, and a message asks you to save.

The buttons do not appear for content elements or for forms with several
records.

..  _which-pages:

Which pages can be published
============================

A page can be published when

*   it is not hidden, and no page above it is hidden;
*   it is within its start and end time, and so are the pages above it. A page
    whose start time lies ahead can be chosen as well, see
    :ref:`start-end-times`;
*   it is not a link, mount point, backend section, spacer, folder or recycler;
*   its parent page is on the target. The root page of the site comes first.

Folders and spacers do not appear in the URLs of the pages below them. Such a
page is published below the nearest page above that is not a folder or spacer.

..  _shortcut-pages:

Shortcuts
---------

A shortcut is published as a redirect page. Its address on the target forwards
to the page it leads to, as in TYPO3, and the pages below it are published at
their usual addresses. The content of a shortcut page is not published; TYPO3
does not show it either. The shortcut mode decides where it leads:

*   :guilabel:`Selected page`: that page, also after it moves. Without a
    selected page, as :guilabel:`First subpage`.
*   :guilabel:`First subpage` and :guilabel:`Random subpage`: the first subpage
    that is on the target, in menu order. A target cannot choose at random. A
    change below the shortcut needs no new publication of the shortcut.
*   :guilabel:`Parent of the current page`: the page above.

The address answers 404 while the page it leads to is not on the target. A
shortcut cannot be published when its selected page does not exist or belongs
to another site, and a translated shortcut cannot be published when the
selected page has no translation in its language.

Redirect pages need Fortlet 0.15.0 or later. A server without that
support refuses the shortcut, and the publication is shown as failed.

A page that still has subpages on the target cannot be removed alone. Remove it
:ref:`with its subpages <publish-subpages>`.

..  _editor-lifetime:

How long browsers keep a page
-----------------------------

:guilabel:`Cache Lifetime` in the page properties (tab :guilabel:`Behaviour`)
is sent with the page: browsers keep the page that long without asking the
server again. A visitor who holds the page sees the old copy until then, also
after you publish a change. Leave the field at its default unless the page may
be outdated that long; the installation may give pages a lifetime of its own,
see :ref:`page-lifetimes`.

..  _left-out:

Content that is left out
========================

Content elements that are hidden, outside their start and end time, restricted
to user groups, or of a type that is not mapped are not published, nor is
anything nested in them. The message after publishing says how many elements
were left out and why.
