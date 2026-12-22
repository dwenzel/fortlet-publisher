..  _publish-shared:

========================
Publish shared documents
========================

Shared documents, such as interface labels, belong to no page and are not
published with pages. The mapping file lists them, see :ref:`shared-documents`.
Publish them after a deployment that changed them, for example translation
files:

..  code-block:: bash

    vendor/bin/typo3 fortlet:shared:publish <site> [<target>]

Without a target, all targets of the site are used. The command lists the result
of each document and locale and ends with a non-zero exit code if one of them
failed.

In the backend, the site's root page offers the same action per target:
:guilabel:`Shared documents` in the header bar, and
:guilabel:`Fortlet > Publish shared documents to …` in the context menu.
