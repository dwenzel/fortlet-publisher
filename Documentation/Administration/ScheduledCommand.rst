..  _scheduled-command:

=================
Scheduled command
=================

The command `fortlet:publish:scheduled` acts on start and end times and sends
queued jobs. Run it every few minutes.

..  code-block:: bash

    vendor/bin/typo3 fortlet:publish:scheduled [<site>] [<target>]

Without arguments it acts on every site and every target.

..  important::

    Without this command, jobs that publish or remove a page with its subpages
    are never sent, waiting pages are not published, and pages stay on the
    target after their end time.

..  _scheduled-setup:

Set it up
=========

In the TYPO3 scheduler, add a task of the type *Execute console commands* and
choose `fortlet:publish:scheduled`.

Or call the command from cron:

..  code-block:: text
    :caption: crontab

    */5 * * * * /path/to/project/vendor/bin/typo3 fortlet:publish:scheduled

A change on the target can be late by up to one interval.

..  _scheduled-run:

What a run does
===============

For each target, a run looks at the start and end times reached since the
previous run and

#.  publishes pages that wait for their start time;
#.  removes published pages whose own end time, or the end time of a page above
    them, was reached;
#.  republishes published pages whose content elements started or ended, if
    their data changed;
#.  removes the :ref:`independent items <independent-items>` of records that
    were deleted or hidden, whose end time was reached, or whose table is no
    longer mapped. A site whose mapping file is missing or invalid has no items
    removed;
#.  sends the queued jobs, publications from the top down and removals from the
    deepest level up;
#.  removes the items of `records` entries with :ref:`publish: withPages
    <publishing-mode>` that no page published on the target refers to any
    more. Jobs remove most of them right after their pages; the run removes
    those a job could not, for example after a failed request or when pages
    ended at their end time. While the references of some published pages are
    not recorded, it removes none and says so in its report, see
    :ref:`usage-rebuild`.

The first run on a target only notes its time. It does not act on the past.

Changes are sent in batch requests of at most :confval:`batchSize
<extension-batchSize>` entries. A rejected entry does not stop the others. If a
request fails as a whole, for example because the target cannot be reached, the
next run sends its entries again. A run takes a lock per site and target, so
overlapping runs do not act twice.

The command reports the numbers per site and target and every failure with its
page or item and the reason. It ends with a non-zero exit code if anything
failed.
