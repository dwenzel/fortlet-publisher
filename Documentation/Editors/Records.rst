..  _publish-records:

=======
Records
=======

Some records, such as contacts, appear on many pages. If the site is configured
for it, they are published once, and pages refer to them.

*   Publishing a page also sends the records it refers to, if they are missing
    on the target or were changed.
*   The edit form and the context menu of such a record offer publishing and
    removing the record alone. All pages that refer to it then show the new
    version without being published again.

A record has its own state per target. It counts as edited when it, or a file it
uses, was changed after its publication. The pages that refer to it do not count
as edited.

A record that is deleted or hidden, or whose end time is reached, is removed
from the targets automatically. Removing a page does not remove the records it
refers to.
