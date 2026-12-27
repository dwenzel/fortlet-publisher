..  _permissions:

===========
Permissions
===========

Admins may publish to every target. Other backend users need the permission for
the target's identifier, granted through a backend user group:

#.  Edit the backend user group and open the tab with its module
    permissions.
#.  Under :guilabel:`Custom module options`, find the section
    :guilabel:`Fortlet Publisher: publish to target`.
#.  Select the targets the group may publish to and save.

..  figure:: /Images/Permissions.png
    :alt: The section "Fortlet Publisher: publish to target" with
        checkboxes for the targets Preview and Production
    :width: 900px
    :zoom: lightbox

    Each usable target is offered as a permission of the group.

The permission applies to every site with a target of that identifier. Which
pages a user can reach still follows from the page mounts and page permissions.
Only usable targets are offered in the list.

The module :guilabel:`Web > Publish` (see :ref:`publish-module`) is granted to
a group like other modules: under :guilabel:`Modules`, select
:guilabel:`Web > Publish`. It shows a user only the targets they may publish
to; a user without any is told so.
