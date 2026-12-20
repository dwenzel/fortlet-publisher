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
    ],
    'types' => ['0' => ['showitem' => 'name, email']],
];
