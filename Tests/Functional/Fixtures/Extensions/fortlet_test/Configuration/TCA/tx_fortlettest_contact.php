<?php

return [
    'ctrl' => [
        'title' => 'Contact',
        'label' => 'name',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'enablecolumns' => ['disabled' => 'hidden', 'starttime' => 'starttime', 'endtime' => 'endtime'],
    ],
    'columns' => [
        'hidden' => ['config' => ['type' => 'check']],
        'starttime' => ['config' => ['type' => 'datetime']],
        'endtime' => ['config' => ['type' => 'datetime']],
        'name' => ['label' => 'Name', 'config' => ['type' => 'input']],
        'email' => ['label' => 'Email', 'l10n_mode' => 'exclude', 'config' => ['type' => 'email']],
        'sys_language_uid' => ['config' => ['type' => 'language']],
        'l10n_parent' => [
            'config' => ['type' => 'select', 'renderType' => 'selectSingle', 'items' => [['label' => '', 'value' => 0]], 'foreign_table' => 'tx_fortlettest_contact'],
        ],
        'photo' => ['label' => 'Photo', 'config' => ['type' => 'file', 'allowed' => 'common-image-types']],
    ],
    'types' => ['0' => ['showitem' => 'name, email, photo']],
];
