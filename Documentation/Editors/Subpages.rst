..  _publish-subpages:

============================
Publish a page with subpages
============================

For a page with subpages, the context menu also offers
:guilabel:`Publish with subpages to …` and
:guilabel:`Remove with subpages from …`. The buttons in the header bar offer the
same.

A dialog asks how many levels below the page to include: one to four, or all. It
shows how many pages the job covers, and how many are left out and why.

..  figure:: /Images/SubpagesDialog.png
    :alt: Dialog "Publish Home with subpages to Production": depth "all
        levels (11 pages)", and one page left out because of its page type
    :width: 470px
    :zoom: lightbox

    The dialog shows the size of the job before it is queued.

The target only accepts a page whose page above is already there. When pages
above the chosen page are not on the target yet, the dialog names them. Check
:guilabel:`Also publish the … page(s) above` to include them in the job: they
are sent first, from the top down. If one of them cannot be published, for
example because it is hidden, the dialog gives the reason and offers nothing;
change that page first. The dialog goes by what was published from this
installation: a page published to the target in another way is not known.

:guilabel:`Queue` does not send the pages at once. It adds a job to the queue,
which is processed in the background, usually every few minutes. The pages are
published as they are when they are sent, so changes made after queueing are
included.

A page has at most one queued action per target. Queueing it again replaces the
earlier one.

After its pages, a job removes the records that follow their pages (see
:ref:`publishing-mode`) and that no page published on the target uses any more,
for example the contacts of a removed branch. They count as entries of the job.

To publish only the pages of a branch that were edited or failed, use the
:ref:`Publish module <publish-module>`.

..  _jobs:

Follow the progress
===================

The item :guilabel:`Fortlet publishing jobs` in the toolbar at the top lists
your jobs that are not finished or were finished within the last 24 hours.
Admins see the jobs of all users. Its badge counts the pending jobs.

..  figure:: /Images/ToolbarJobs.png
    :alt: List of publishing jobs: one waits for the next scheduled run and
        can be cancelled, two are finished, each with one failed page and its
        reason
    :width: 500px
    :zoom: lightbox

    The number at the toolbar item is the number of pending jobs.

For each job it shows how many of its pages were sent, how many failed, how
many were cancelled, and the failed pages with their reasons. When the target
rejected a page, the reason names the target's first three objections, each
with the place in the data it concerns, for example
`rejected: Invalid page [/parent: parent page is not stored]`. Failed and
cancelled pages are not counted as sent. The list is refreshed every 10 seconds
while a job is pending.

:guilabel:`Cancel` drops the pages of a job that are not sent yet. Pages already
sent stay as they are. Finished jobs are deleted after 30 days.
