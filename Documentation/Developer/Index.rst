..  _developer:

==============
For developers
==============

An installation can add converters, sources of menu lists and sources of shared
documents, and it can replace the page mapping. Each is a service with
autoconfiguration; its :php:`name()` is the value of `as` in the mapping file
and must be unique.

..  toctree::
    :titlesonly:

    Converters
    Sources
    PageMapper
    Tests
