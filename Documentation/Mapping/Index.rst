..  _mapping:

=======
Mapping
=======

The mapping file says how TYPO3 content becomes the pages and items of the
Fortlet template set. It is a YAML file of the installation, usually in the site
package, and is named in the site configuration:

..  code-block:: yaml
    :caption: config/sites/example/config.yaml (excerpt)

    fortletMapping: 'EXT:my_sitepackage/Configuration/Fortlet/mapping.yaml'

The type, slot and property names on the target are defined by the template set.
See `Fortlet: type definitions
<https://dwenzel.github.io/fe-server/templates/types>`__.

..  toctree::
    :titlesonly:

    PagesAndContent
    Converters
    Images
    IndependentItems
    Selections
    Navigation
    SharedDocuments
    Check
