..  _start-end-times:

===================
Start and end times
===================

Start and end times of pages and content elements are respected:

*   **A page before its start time** can be chosen for publishing. Nothing is
    sent yet: the page waits and is published on that target once its start time
    is reached. Removing it from the target ends the wait.
*   **A page after its end time** is removed from the targets automatically,
    together with its published subpages.
*   **A content element that starts or ends** leads to its page being published
    again, if the page was published before.

These changes are made in the background at regular intervals, usually a few
minutes after the time. The administrators set the interval, see
:ref:`scheduled-command`.
