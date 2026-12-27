<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return [
    'module-fortlet-publisher' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:fortlet_publisher/Resources/Public/Icons/Extension.svg',
    ],
    'fortlet-status-bar' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:fortlet_publisher/Resources/Public/Icons/status-bar.svg',
    ],
];
