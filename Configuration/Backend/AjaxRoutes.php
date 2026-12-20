<?php

declare(strict_types=1);

use Dwenzel\FortletPublisher\Controller\PageActionController;
use Dwenzel\FortletPublisher\Controller\QueueController;

return [
    'fortlet_publisher_page' => [
        'path' => '/fortlet-publisher/page',
        'methods' => ['POST'],
        'target' => PageActionController::class . '::handle',
    ],
    'fortlet_publisher_queue' => [
        'path' => '/fortlet-publisher/queue',
        'methods' => ['POST'],
        'target' => QueueController::class . '::handle',
    ],
];
