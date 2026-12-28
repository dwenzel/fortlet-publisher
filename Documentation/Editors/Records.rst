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
