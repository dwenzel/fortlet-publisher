<?php

return [
    'ctrl' => [
        'title' => 'Contact',
        'label' => 'name',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'enablecolumns' => ['disabled' => 'hidden'],
    ],
    'columns' => [
        'hidden' => ['config' => ['type' => 'check']],
        'name' => ['label' => 'Name', 'config' => ['type' => 'input']],
        'email' => ['label' => 'Email', 'config' => ['type' => 'email']],
        'photo' => ['label' => 'Photo', 'config' => ['type' => 'file', 'allowed' => 'common-image-types']],
    ],
    'types' => ['0' => ['showitem' => 'name, email, photo']],
];
