<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Fortlet Publisher',
    'description' => 'Publishes TYPO3 content as pure data to Fortlet targets, servers that deliver it as a website.',
    'category' => 'be',
    'version' => '0.1.1',
    'state' => 'beta',
    'author' => 'Dirk Wenzel',
    'constraints' => [
        'depends' => [
            'php' => '8.3.0-8.5.99',
            'typo3' => '13.4.0-14.99.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
