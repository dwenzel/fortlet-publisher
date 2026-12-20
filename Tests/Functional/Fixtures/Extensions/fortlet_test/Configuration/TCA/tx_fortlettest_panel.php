<?php

return [
    'ctrl' => [
        'title' => 'Panel',
        'label' => 'title',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'sortby' => 'sorting',
        'delete' => 'deleted',
        'hideTable' => true,
        'versioningWS' => true,
        'enablecolumns' => ['disabled' => 'hidden'],
    ],
    'columns' => [
        'hidden' => ['config' => ['type' => 'check']],
        'parent_uid' => ['config' => ['type' => 'passthrough']],
        'title' => ['label' => 'Title', 'config' => ['type' => 'input']],
        'body' => ['label' => 'Body', 'config' => ['type' => 'text']],
    ],
    'types' => ['0' => ['showitem' => 'title, body']],
];
