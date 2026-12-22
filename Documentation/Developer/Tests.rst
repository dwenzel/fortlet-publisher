..  _tests:

=======================
Tests and documentation
=======================

Run the tests and the static analysis with Composer:

..  code-block:: bash

    composer install
    composer test:unit
    composer test:functional
    composer phpstan

Functional tests use SQLite and need the PHP extension `pdo_sqlite`.

Render this documentation with Docker:

..  code-block:: bash

    docker run --rm --pull always -v $(pwd):/project -it \
      ghcr.io/typo3-documentation/render-guides:latest --config=Documentation

The result is in :file:`Documentation-GENERATED-temp/Index.html`.

The behaviour of the extension is specified in the folder
`openspec/specs <https://github.com/dwenzel/fortlet-publisher/tree/main/openspec/specs>`__
of the repository.
