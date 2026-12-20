<?php

declare(strict_types=1);

use Dwenzel\FortletPublisher\Controller\PageActionController;

return [
    'fortlet_publisher_page' => [
        'path' => '/fortlet-publisher/page',
        'methods' => ['POST'],
        'target' => PageActionController::class . '::handle',
    ],
];
