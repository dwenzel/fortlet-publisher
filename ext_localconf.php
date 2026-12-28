<?php

declare(strict_types=1);

defined('TYPO3') or die();

// Keeps status icons of the selected page tree node readable (see the stylesheet).
$GLOBALS['TYPO3_CONF_VARS']['BE']['stylesheets']['fortlet_publisher'] = 'EXT:fortlet_publisher/Resources/Public/Css/backend.css';

// Queues published page translations whose place on a target changes.
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['fortlet_publisher'] = \Dwenzel\FortletPublisher\Hook\TranslationPlacesHook::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass']['fortlet_publisher'] = \Dwenzel\FortletPublisher\Hook\TranslationPlacesHook::class;

// Warns editors who hide or delete a record that published pages use.
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['fortlet_publisher_usage'] = \Dwenzel\FortletPublisher\Hook\UsageWarningHook::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass']['fortlet_publisher_usage'] = \Dwenzel\FortletPublisher\Hook\UsageWarningHook::class;

// Names the published pages that use a record above its edit form.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['tcaDatabaseRecord'][\Dwenzel\FortletPublisher\Form\UsageNoticeProvider::class] = [
    'depends' => [\TYPO3\CMS\Backend\Form\FormDataProvider\DatabaseEditRow::class],
];

// SHA-256 digests of files uploaded to targets, computed again only when a file changed.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['fortlet_publisher_digests'] ??= [
    'frontend' => \TYPO3\CMS\Core\Cache\Frontend\VariableFrontend::class,
    'backend' => \TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend::class,
    'options' => ['defaultLifetime' => 0],
    'groups' => ['system'],
];
