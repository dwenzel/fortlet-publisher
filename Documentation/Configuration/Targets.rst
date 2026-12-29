..  _targets:

=======
Targets
=======

Each site declares the Fortlet servers it publishes to in its site
configuration, next to an id namespace:

..  code-block:: yaml
    :caption: config/sites/example/config.yaml (excerpt)

    fortletIdNamespace: 3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10
    fortletMapping: 'EXT:my_sitepackage/Configuration/Fortlet/mapping.yaml'
    fortletTargets:
      - identifier: preview
        label: Preview
        baseUrl: 'https://preview.example.org'
        apiKey: '%env(FORTLET_PREVIEW_KEY)%'
        fileBaseUrl: 'https://cms.example.org'
      - identifier: production
        label: Production
        baseUrl: 'https://fortlet.example.org'
        apiKey: '%env(FORTLET_PRODUCTION_KEY)%'
        files: upload

A target with an invalid entry cannot be used. The same holds for a target
whose API key is empty after the placeholder is resolved.

..  _site-options:

Options of the site
===================

..  confval-menu::
    :name: site-options-menu
    :display: table
    :type:
    :default:
    :required:

..  confval:: fortletIdNamespace
    :name: site-fortletIdNamespace
    :type: string (UUID)
    :required: true

    The namespace the ids of published pages and items are derived from. See
    :ref:`id-namespace`.

..  confval:: fortletTargets
    :name: site-fortletTargets
    :type: list of targets
    :default: none

    The Fortlet servers of the site, see :ref:`target-options`. A site without
    this option publishes nothing.

..  confval:: fortletMapping
    :name: site-fortletMapping
    :type: string (path)
    :default: none

    The mapping file, as an extension path (:file:`EXT:…`) or a path relative
    to the project root. See :ref:`mapping`. Without it, pages are published
    with their structure only.

..  confval:: fortletLanguages
    :name: site-fortletLanguages
    :type: `perTarget` or `all`
    :default: `perTarget`

    Whether each target lists its languages or every target receives all
    languages of the site. See :ref:`languages`.

..  _target-options:

Options of a target
===================

..  confval-menu::
    :name: target-options-menu
    :display: table
    :type:
    :default:
    :required:

..  confval:: identifier
    :name: target-identifier
    :type: string
    :required: true

    Unique within the site; lowercase letters, digits, `-` and `_`. It also
    names the :ref:`permission <permissions>` to publish to the target.

..  confval:: label
    :name: target-label
    :type: string
    :default: the identifier

    The name shown to editors.

..  confval:: baseUrl
    :name: target-baseUrl
    :type: string (URL)
    :required: true

    Absolute `http` or `https` address of the Fortlet server.

..  confval:: apiKey
    :name: target-apiKey
    :type: string
    :required: true

    The key the server expects in the `X-Api-Key` header. See :ref:`api-key`.

..  confval:: files
    :name: target-files
    :type: `external` or `upload`
    :default: `external`

    How the target receives files. See :ref:`target-files-page`.

..  confval:: fileBaseUrl
    :name: target-fileBaseUrl
    :type: string (URL)
    :default: scheme and host of the site's base URL

    For external files: absolute `http` or `https` address of the host that
    serves the files of the CMS to visitors of this target. A site whose base
    has no host needs it.

..  confval:: languages
    :name: target-languages
    :type: list of integers
    :default: none

    Ids of the site languages the target receives besides the default language,
    for example `[1]`. Not allowed with `fortletLanguages: all`. See
    :ref:`languages`.

..  confval:: pageLifetimes
    :name: target-pageLifetimes
    :type: boolean
    :default: `true`

    With `false`, pages are sent to this target without a lifetime for browser
    caches, so it shows every publication at once, for example a preview. See
    :ref:`page-lifetimes`.

..  _api-key:

Keep the API key out of files
=============================

Use an `%env()%` placeholder and set the variable in the environment of the web
server and of the command line. The key is then neither in files under version
control nor in the database.

TYPO3 stores the resolved site configuration in its core cache. Flush the
caches after changing a variable. The key does not appear in messages, logs or
publication records.

..  _id-namespace:

Id namespace
============

The ids of published pages and items are UUIDs (version 5) derived from the
namespace and the record. Publishing a record again therefore addresses the
same page or item on every target. Generate the namespace once per site:

..  code-block:: bash

    uuidgen | tr A-Z a-z

*   Keep it when the database is copied to another installation that should keep
    addressing the same content on the targets.
*   Use a different one for an installation that publishes to the same server
    but must not overwrite the content of the first, for example a test copy.

..  warning::

    Changing the namespace gives every record a new id. What was published
    under the old ids stays on the targets until it is removed.
