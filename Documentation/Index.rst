..  _start:

=================
Fortlet Publisher
=================

:Extension key:
    fortlet_publisher

:Package name:
    dwenzel/fortlet-publisher

:Version:
    |release|

:Language:
    en

:Author:
    Dirk Wenzel & contributors

:License:
    This document is published under the
    `Creative Commons BY 4.0 <https://creativecommons.org/licenses/by/4.0/>`__
    license.

:Rendered:
    |today|

----

This extension publishes TYPO3 content as pure data to one or more Fortlet
servers, for example a preview and a production server. Fortlet stores the data
and delivers the website.

----

..  card-grid::
    :columns: 1
    :columns-md: 2
    :gap: 4
    :class: pb-4
    :card-height: 100

    ..  card:: :ref:`Introduction <introduction>`

        What the extension does, what Fortlet is, and how the two work
        together.

    ..  card:: :ref:`Installation <installation>`

        Requirements, installation with Composer, and the first publication.

    ..  card:: :ref:`Configuration <configuration>`

        Targets, files, id namespace, permissions and languages of a site.

    ..  card:: :ref:`For editors <editors>`

        Publish and remove pages and records, and read their state.

    ..  card:: :ref:`Administration <administration>`

        The scheduled command, shared documents, and what to do when
        publishing fails.

    ..  card:: :ref:`Mapping <mapping>`

        Map pages, content elements and records to the types of a template
        set.

    ..  card:: :ref:`For developers <developer>`

        Add converters and sources, replace the page mapping, run the tests.

..  toctree::
    :hidden:
    :maxdepth: 2
    :titlesonly:

    Introduction/Index
    Installation/Index
    Configuration/Index
    Editors/Index
    Administration/Index
    Mapping/Index
    Developer/Index

..  toctree::
    :hidden:

    Sitemap
