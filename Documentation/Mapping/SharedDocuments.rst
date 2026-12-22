..  _shared-documents:

================
Shared documents
================

Some data belongs to no page, such as the texts of the interface ("Search",
"Close menu"). Fortlet stores such documents by name, and templates read them on
every page. The mapping file lists them under `shared`:

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    shared:
      labels:
        as: labels
        files:
          - 'EXT:my_components/Resources/Private/Language/locallang.xlf'
          - 'EXT:my_sitepackage/Resources/Private/Language/locallang.xlf'

The key, here `labels`, is the name of the document. The template set must
declare it as shared data. Letters, digits, `-` and `_` are allowed.

..  confval:: as
    :name: shared-as
    :type: string
    :required: true

    The source that computes the document. The extension provides `labels`;
    installations can :ref:`add sources <own-shared-source>`.

..  confval:: perLanguage
    :name: shared-perLanguage
    :type: boolean
    :default: `true`

    Publishes the document once per language the target receives, with the
    locale of the language. With `false` it is published once, for the default
    language, and applies to every locale.

..  confval:: files
    :name: shared-files
    :type: list of paths
    :required: true

    For the source `labels`: the translation files (XLIFF). Where a translation
    is missing, the source text is used. A later file overrides labels of the
    same id.

The source `labels` splits ids at dots into nested objects, so `menu.open`
becomes `{"menu": {"open": "…"}}`. An id that is also the start of another id,
such as `menu` and `menu.open`, is a conflict: the later one replaces the
earlier. The document is still published, and the conflict is shown as a
warning.

Shared documents are published separately from pages, see :ref:`publish-shared`.
