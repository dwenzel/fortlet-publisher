<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use TYPO3\CMS\Core\Database\RelationHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The records a relation field of a record refers to, in the order of the
 * relation: live records in the default language or all languages, not deleted.
 * Visibility is checked by the caller.
 */
final class RelationResolver
{
    /**
     * @param array<string, mixed> $record
     * @return list<array{table: string, record: array<string, mixed>}>
     */
    public function related(string $table, array $record, string $field): array
    {
        $configuration = Tca::fieldConfiguration($table, $field);
        if ($configuration === null || !isset($configuration['type'])) {
            return [];
        }
        $handler = GeneralUtility::makeInstance(RelationHandler::class);
        $value = $record[$field] ?? null;
        $handler->initializeForField($table, $configuration, $record, is_int($value) || is_float($value) || is_string($value) ? $value : null);
        $handler->getFromDB();

        $result = [];
        foreach ($handler->getResolvedItemArray() as $item) {
            $relatedTable = $item['table'] ?? null;
            $related = $item['record'] ?? null;
            if (is_string($relatedTable) && is_array($related) && self::isLiveDefault($relatedTable, $related)) {
                /** @var array<string, mixed> $related */
                $result[] = ['table' => $relatedTable, 'record' => $related];
            }
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $record
     */
    private static function isLiveDefault(string $table, array $record): bool
    {
        $deleted = Tca::ctrlField($table, 'delete');
        if ($deleted !== null && Tca::int($record[$deleted] ?? null) !== 0) {
            return false;
        }
        if (Tca::int($record['t3ver_wsid'] ?? null) !== 0) {
            return false;
        }
        $language = Tca::ctrlField($table, 'languageField');

        return $language === null || Tca::int($record[$language] ?? null) <= 0;
    }
}
