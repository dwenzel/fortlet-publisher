..  _navigation:

====================
Navigation and menus
====================

Fortlet builds menus from the navigation data of the pages. The mapping file
configures it under `pages.navigation`:

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    pages:
      navigation:
        title: nav_title
        hidden: { field: nav_hide, as: boolean }
        position: { field: sorting, as: integer }
        # a converter of the installation
        section: { as: subSite }

..  confval:: title
    :name: navigation-title
    :type: string

    The title in menus. When it is empty, the target uses the page title.

..  confval:: hidden
    :name: navigation-hidden
    :type: boolean

    Whether the page is kept out of menus. A page in a folder or spacer is
    always sent as hidden, since TYPO3's menus of the page above do not reach it
    either.

..  confval:: position
    :name: navigation-position
    :type: integer

    The position among the siblings. After a page is moved, TYPO3 may renumber
    its siblings. Publish them again if the order on the target is wrong.

..  confval:: section
    :name: navigation-section
    :type: boolean

    Whether the page starts a section of the site; menus can start there. Which
    pages do so depends on the site, so the installation registers a
    :ref:`converter <own-converter>` for it.

Only the configured properties are sent. Without `pages.navigation` no
navigation is sent. A value of another type stops the publication with a message
naming the property.

..  _menu-lists:

Menu lists
==========

Some menus list pages the site chooses, such as a footer menu with the pages of
a folder. A page carries such lists by name. A page without a list of a name
uses the list of the nearest page above that has one.

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    pages:
      navigation:
        title: nav_title
        menus:
          footer:
            as: folder
            folder: { as: siteSetting, setting: footer.folder }
          accessibility:
            as: pages
            entries:
              - page: { as: siteSetting, setting: accessibility.signLanguage }
                values: { isSignLanguage: true }

`folder`
    Lists the subpages of the folder whose uid the property `folder` computes. A
    page for which it computes no value carries no list. For a folder without
    visible pages, `whenEmpty: empty` (the default) sends an empty menu, and
    `whenEmpty: inherit` sends none, so that the list of a page above applies.

`pages`
    Lists the pages named by `entries`, each with optional `values` for the
    template. The names `title`, `path`, `active`, `current` and `external` are
    reserved.

Installations can :ref:`add sources <own-menu-source>`.

Entries follow TYPO3's menus: pages that are hidden, kept out of menus, outside
their publication period or restricted to user groups are left out, and so are
folders and spacers. In a menu list, a shortcut is sent as its target page with
the title of the shortcut, a link page as its address with its title. A
published shortcut itself is a redirect page (see :ref:`shortcut-pages`); tree
menus of the target list it with its own address.

The converter :confval:`siteSetting <converter-siteSetting>` gives a value on
the root page and its translations only. Lists from site settings are therefore
carried by the start page of each language.

..  important::

    A list is sent with the page that carries it. After the pages of a menu
    folder changed, publish that page again, usually the site's root page.
