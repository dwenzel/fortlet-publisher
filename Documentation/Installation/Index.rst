..  _installation:

============
Installation
============

..  _requirements:

Requirements
============

*   TYPO3 13.4 LTS or 14
*   PHP 8.3, 8.4 or 8.5
*   A Fortlet server 0.1 or later that the TYPO3 server can reach over HTTP or
    HTTPS, and its API key. Language menus need Fortlet 0.8 or later (see
    :ref:`translations-language-menus`). See `Fortlet: installation
    <https://dwenzel.github.io/fe-server/operators/>`__.
*   Optional, but needed for start and end times and for publishing with
    subpages: the TYPO3 scheduler or cron, see :ref:`scheduled-command`.

..  _install-composer:

Install with Composer
=====================

..  code-block:: bash

    composer require dwenzel/fortlet-publisher

..  note::

    Projects created from the TYPO3 base distribution can pin PHP 8.2 for
    Composer in the option `config.platform.php` of :file:`composer.json`.
    Composer then refuses the extension, whatever PHP version is installed.
    Set the option to the PHP version of your server first, for example with
    :bash:`composer config platform.php 8.4.0`.

Then set up the extension, so that its database tables for publications, the
queue and the cache of file digests exist:

..  code-block:: bash

    vendor/bin/typo3 extension:setup -e fortlet_publisher

Run this command again after each update of the extension.

..  _install-ter:

Install from the TER
====================

In an installation without Composer, get the extension `fortlet_publisher` in
the backend module :guilabel:`Admin Tools > Extensions`, or download it from
the `TYPO3 Extension Repository
<https://extensions.typo3.org/extension/fortlet_publisher>`__, and activate
it. Activating it creates its database tables; after an update, run
:guilabel:`Admin Tools > Maintenance > Analyze Database Structure`.

..  _first-publication:

First publication
=================

A site can publish as soon as it knows a target. Without a mapping file, pages
are published with their structure only: id, parent, name, slug, title and
description.

#.  Create an id namespace for the site:

    ..  code-block:: bash

        uuidgen | tr A-Z a-z

#.  Add the namespace and a target to the site configuration:

    ..  code-block:: yaml
        :caption: config/sites/example/config.yaml (excerpt)

        fortletIdNamespace: 3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10
        fortletTargets:
          - identifier: preview
            label: Preview
            baseUrl: 'https://preview.example.org'
            apiKey: '%env(FORTLET_PREVIEW_KEY)%'
            fileBaseUrl: 'https://cms.example.org'

#.  Set the environment variable :bash:`FORTLET_PREVIEW_KEY` for the web server
    and the command line, and flush the caches:

    ..  code-block:: bash

        vendor/bin/typo3 cache:flush

#.  Open the context menu of the site's root page in the page tree and choose
    :guilabel:`Fortlet > Publish to Preview`.

A notification says whether the page was published. The next steps are
:ref:`permissions for editors <permissions>`, the :ref:`scheduled command
<scheduled-command>` and a :ref:`mapping file <mapping>` for the content.
