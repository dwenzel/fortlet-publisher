..  _publish-records:

=======
Records
=======

Some records, such as contacts, appear on many pages. If the site is configured
for it, they are published once, and pages refer to them. Publishing a page also
sends the records it refers to, if they are missing on the target or were
changed.

The configuration chooses, per kind of record, how they are published (see
:ref:`publishing-mode`):

Records that follow their pages
    They are on a target exactly while a published page there uses them. When
    the last such page is removed, or published without the record, the record
    is removed with it. The edit form and the context menu offer only
    :guilabel:`Update on …`: when the record is on a target and was edited
    since, it sends the new version there. All pages that use it then show the
    new version without being published again.

Records with a lifecycle of their own
    The edit form and the context menu offer publishing and removing the record
    alone, as for a page. The record stays on the target when no page uses it
    any more. Lists on the target, such as events, can show such records without
    any page referring to them.

A record has its own state per target. It counts as edited when it, or a file it
uses, was changed after its publication. The pages that refer to it do not count
as edited.

A record that is deleted or hidden, or whose end time is reached, is removed
from the targets automatically.

..  _record-usage:

Where a record is used
======================

A page uses a record when one of its content elements relates to the record or
to one of its translations, directly or through an element the page includes,
such as a shortcut element. Hidden and deleted elements do not count, a hidden
page counts as not published, and a translated page counts as a page of its own.

*   The edit form of a record names the published pages that use it, per target
    you may publish to: up to five, and how many more.
*   The :ref:`Publish module <module-records>` shows, for each record, how many
    pages use it and how many of them are published, and lists them on request.
*   When you hide or delete a record that published pages use, a warning names
    those pages. The record is removed from the target at the next scheduled
    run, and the pages are then shown without it.

These numbers come from TYPO3's reference index. They show the current state in
TYPO3, which can differ from what a target holds until the pages are published
again. If they look wrong, an administrator can update the reference index with
:bash:`vendor/bin/typo3 referenceindex:update`.
