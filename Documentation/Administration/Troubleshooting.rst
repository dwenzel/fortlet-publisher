..  _troubleshooting:

===============
Troubleshooting
===============

..  _trouble-no-target:

No Fortlet entries in the backend
=================================

*   The page belongs to a site without a usable target. Check
    :confval:`fortletIdNamespace <site-fortletIdNamespace>` and the
    :ref:`options of the target <target-options>`, and whether the variable of
    the API key is set for the web server.
*   The user has no :ref:`permission <permissions>` for a target.
*   The caches were not flushed after a change of the configuration or of an
    environment variable.

..  _trouble-page-refused:

A page cannot be published
==========================

Hidden pages, pages after their end time and pages below such pages are not
published, nor are links, mount points, folders and spacers. A shortcut is
refused when its selected page does not exist, belongs to another site or has
no translation in the shortcut's language. The message gives the reason. See
:ref:`which-pages` and :ref:`shortcut-pages`.

If the target reports that the parent is missing, publish the page above first,
or publish the page above with its subpages. The dialog for publishing with
subpages names the pages above that are not on the target and can include them.
The reasons the target gave are shown in the page tree and the toolbar of jobs,
also for pages sent by the scheduled command.

..  _trouble-types:

The target does not define a type or slot
=========================================

The mapping file names a type or slot the template set on the target does not
have. The page was not sent. Compare the mapping file with the target:

..  code-block:: bash

    vendor/bin/typo3 fortlet:mapping:check <site> <target>

See :ref:`mapping-check`.

..  _trouble-connection:

The target refuses the API key or cannot be reached
===================================================

*   *Refused the API key*: the variable differs from the key of the server, or
    the caches still hold an old value.
*   *Could not be reached*: check the address, firewalls and the proxy settings
    of TYPO3 (`$GLOBALS['TYPO3_CONF_VARS']['HTTP']`), which the extension uses.
    Requests time out after 10 seconds, uploads after 60 seconds.

..  _trouble-queue:

Jobs stay in the queue
======================

The :ref:`scheduled command <scheduled-command>` does not run, or the target
cannot be reached. Run the command by hand and read its report.

..  _trouble-images:

Images are missing after temporary files were removed
=====================================================

Scaled images are kept in the processing folder of the storage. After they were
removed, for example with :guilabel:`Remove Temporary Assets`, publish the pages
again.

..  _trouble-language-menu:

A language menu leaves out a translation
========================================

The translation was published before translations named their default page.
Publish it again; see :ref:`translations-language-menus`. A menu also leaves out
a language whose translation of the page is not on the target.
