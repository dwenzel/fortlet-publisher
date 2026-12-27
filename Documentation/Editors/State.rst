..  _state:

===================
State of publishing
===================

The page tree shows a thin bar at the right edge of each page that is published,
waiting or queued. Point at it to read the state for each target.

..  figure:: /Images/PageTreeStates.png
    :alt: Page tree with coloured bars: published pages green, queued pages
        dark, an edited page yellow, a failed page red and a waiting page blue
    :width: 300px
    :zoom: lightbox

    The bars at the right edge show the state of each page.

The colour follows the most important state, in this order:

..  list-table::
    :header-rows: 1
    :widths: 20 80

    *   -   Colour
        -   State
    *   -   Error
        -   The last attempt failed: the target rejected it or did not answer,
            or a check before sending failed.
    *   -   Warning
        -   The page was edited since its publication.
    *   -   Notice
        -   The page is queued for publication or removal.
    *   -   Information
        -   The page waits for its start time.
    *   -   Success
        -   The page is published.

..  note::

    Some problems are found before anything is sent, for example a type the
    target does not define, or a target that cannot be reached for this check.
    They count as a failed attempt too: the page is marked red with the
    message you were shown. When it was published before, the target keeps
    that earlier version.

For a failed attempt, the text names the reason: the target's message and,
when it rejected the page, its first three objections with the place in the
data each concerns, for example
`last attempt failed (rejected): Invalid page [/parent: parent page is not stored]`.
The objections are kept until the page is published successfully.

Pages without a bar were never published. The :guilabel:`Publish` button shows
the same states in words.

..  _edited:

When a page counts as edited
============================

A page counts as edited when, after its publication,

*   the page or one of its content elements was saved, including nested and
    deleted elements;
*   an image or file used on it was added, changed (for example its crop or
    alternative text), removed, replaced, renamed or moved;
*   the metadata of such a file in the default language was changed;
*   for a translation: its place changed, because a translation above it became
    publishable or stopped being so.

Changes to other records the page only refers to, for example addresses, do not
count. Records that are published on their own have :ref:`their own state
<publish-records>`.

Nothing is sent when a page is marked as edited. You decide when to publish it
again.

The :ref:`Publish module <publish-module>` shows the state of a whole branch at
once, with counts per target.
