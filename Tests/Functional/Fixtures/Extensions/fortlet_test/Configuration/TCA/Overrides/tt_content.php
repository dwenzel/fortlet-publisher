<?php

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTCAcolumns('tt_content', [
    'tx_test_parent' => ['config' => ['type' => 'passthrough']],
    'tx_test_panels' => [
        'label' => 'Panels',
        'config' => [
            'type' => 'inline',
            'foreign_table' => 'tx_fortlettest_panel',
            'foreign_field' => 'parent_uid',
            'foreign_sortby' => 'sorting',
        ],
    ],
    'tx_test_contacts' => [
        'label' => 'Contacts',
        'config' => [
            'type' => 'group',
            'allowed' => 'tx_fortlettest_contact',
        ],
    ],
    'tx_test_hide_image' => ['label' => 'Hide image', 'config' => ['type' => 'check']],
    'tx_test_hide_text' => ['label' => 'Hide text', 'config' => ['type' => 'check']],
    'tx_test_entries' => [
        'label' => 'Entries',
        'config' => [
            'type' => 'group',
            'allowed' => 'tx_fortlettest_contact,tx_fortlettest_panel',
        ],
    ],
]);
