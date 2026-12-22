<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\RelationHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The records a relation field of a record refers to, in the order of the
 * relation: live records in the default language or all languages, not deleted;
 * on request also translated records. Visibility is checked by the caller.
 */
final class RelationResolver
{
    /**
     * @param array<string, mixed> $record
     * @param bool $translations whether translated records are kept
     * @return list<array{table: string, record: array<string, mixed>}>
     */
    public function related(string $table, array $record, string $field, bool $translations = false): array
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
            if (is_string($relatedTable) && is_array($related) && self::isLive($relatedTable, $related, $translations, LanguageChain::languageOf($table, $record))) {
                /** @var array<string, mixed> $related */
                $result[] = ['table' => $relatedTable, 'record' => $related];
            }
        }

        return $result;
    }

    /**
     * Records of a table by uid, in the order of the uids, as a FlexForm stores the records
     * it refers to: live records of any language, not deleted.
     *
     * @param list<int> $uids
     * @return list<array<string, mixed>>
     */
    public function records(string $table, array $uids): array
    {
        $uids = array_values(array_unique(array_filter($uids, static fn(int $uid): bool => $uid > 0)));
        if ($uids === [] || !Tca::exists($table)) {
            return [];
        }
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('*')
            ->from($table)
            ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)))
            ->executeQuery()
            ->fetchAllAssociative();
        $byUid = [];
        foreach ($rows as $row) {
            /** @var array<string, mixed> $row */
            if (self::isLive($table, $row, true)) {
                $byUid[Tca::int($row['uid'] ?? null)] = $row;
            }
        }
        $result = [];
        foreach ($uids as $uid) {
            if (isset($byUid[$uid])) {
                $result[] = $byUid[$uid];
            }
        }

        return $result;
    }

    /**
     * The live translation of a record in a language, not deleted; null if there is none.
     *
     * @return array<string, mixed>|null
     */
    public function translation(string $table, int $uid, int $language): ?array
    {
        $languageField = Tca::ctrlField($table, 'languageField');
        $parentField = Tca::ctrlField($table, 'transOrigPointerField');
        if ($uid <= 0 || $language <= 0 || $languageField === null || $parentField === null) {
            return null;
        }
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('*')
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq($parentField, $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq($languageField, $queryBuilder->createNamedParameter($language, Connection::PARAM_INT)),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
        foreach ($rows as $row) {
            /** @var array<string, mixed> $row */
            if (self::isLive($table, $row, true)) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $record
     */
    private static function isLive(string $table, array $record, bool $translations, int $holderLanguage = 0): bool
    {
        $deleted = Tca::ctrlField($table, 'delete');
        if ($deleted !== null && Tca::int($record[$deleted] ?? null) !== 0) {
            return false;
        }
        if (Tca::int($record['t3ver_wsid'] ?? null) !== 0) {
            return false;
        }
        $language = Tca::ctrlField($table, 'languageField');

        if ($translations || $language === null) {
            return true;
        }
        // a translated holder has its own file references and inline records in its language
        $recordLanguage = Tca::int($record[$language] ?? null);

        return $recordLanguage <= 0 || ($holderLanguage > 0 && $recordLanguage === $holderLanguage);
    }
}
