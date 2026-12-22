..  _extension-configuration:

=======================
Extension configuration
=======================

The extension configuration is found in the backend under the settings of the
installation, or in :file:`config/system/settings.php`.

..  confval:: batchSize
    :name: extension-batchSize
    :type: integer
    :default: 50

    The most entries the :ref:`scheduled command <scheduled-command>` sends in
    one batch request.

..  code-block:: php
    :caption: config/system/settings.php (excerpt)

    return [
        'EXTENSIONS' => [
            'fortlet_publisher' => [
                'batchSize' => '50',
            ],
        ],
    ];
