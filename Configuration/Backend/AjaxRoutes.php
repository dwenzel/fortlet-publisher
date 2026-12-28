<?php

declare(strict_types=1);

use Dwenzel\FortletPublisher\Controller\PageActionController;
use Dwenzel\FortletPublisher\Controller\QueueController;
use Dwenzel\FortletPublisher\Controller\RecordActionController;
use Dwenzel\FortletPublisher\Controller\UsageController;

return [
    'fortlet_publisher_page' => [
        'path' => '/fortlet-publisher/page',
        'methods' => ['POST'],
        'target' => PageActionController::class . '::handle',
    ],
    'fortlet_publisher_record' => [
        'path' => '/fortlet-publisher/record',
        'methods' => ['POST'],
        'target' => RecordActionController::class . '::handle',
    ],
    'fortlet_publisher_queue' => [
        'path' => '/fortlet-publisher/queue',
        'methods' => ['POST'],
        'target' => QueueController::class . '::handle',
    ],
    'fortlet_publisher_usage' => [
        'path' => '/fortlet-publisher/usage',
        'methods' => ['GET'],
        'target' => UsageController::class . '::handle',
    ],
];
