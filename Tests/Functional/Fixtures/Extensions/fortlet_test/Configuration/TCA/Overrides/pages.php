<?php

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTCAcolumns('pages', [
    'tx_test_start_date' => ['label' => 'Start date', 'config' => ['type' => 'datetime', 'format' => 'date']],
    'tx_test_start_time' => ['label' => 'Start time', 'config' => ['type' => 'datetime', 'format' => 'time']],
    'tx_test_end_date' => ['label' => 'End date', 'config' => ['type' => 'datetime', 'format' => 'date']],
    'tx_test_end_time' => ['label' => 'End time', 'config' => ['type' => 'datetime', 'format' => 'time']],
]);
