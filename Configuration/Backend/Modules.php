<?php

declare(strict_types=1);

use Dwenzel\FortletPublisher\Controller\PublishModuleController;

/**
 * The publishing module: the page tree as navigation, a list of the selected page and its
 * subpages with their state on each target, and actions that enqueue jobs.
 */
return [
    'web_fortletpublisher' => [
        'parent' => 'web',
        'position' => ['after' => 'web_list'],
        'access' => 'user',
        'path' => '/module/web/fortlet-publisher',
        'iconIdentifier' => 'module-fortlet-publisher',
        'labels' => 'LLL:EXT:fortlet_publisher/Resources/Private/Language/locallang_mod.xlf',
        'packageName' => 'dwenzel/fortlet-publisher',
        'navigationComponent' => '@typo3/backend/tree/page-tree-element',
        'routes' => [
            '_default' => [
                'target' => PublishModuleController::class . '::handleRequest',
            ],
        ],
        'moduleData' => [
            'depth' => 1,
            'language' => 0,
            'target' => '',
            'states' => '',
        ],
    ],
];
