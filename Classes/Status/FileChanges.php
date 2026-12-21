<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Status;

use Doctrine\DBAL\ArrayParameterType;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

/**
 * When the files and file reference fields that publications used changed last, from the
 * file usage recorded with each publication.
 */
final readonly class FileChanges
{
    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * Latest change per publication of the files and file reference fields it used:
     * references of the recorded fields (including deleted ones), the default-language
     * metadata of the recorded files and the files themselves. A recorded file that is
     * gone or missing counts as changed now.
     *
     * @param list<int> $publications
     * @return array<int, int>
     */
    public function times(array $publications): array
    {
        $publications = array_values(array_filter($publications, static fn(int $uid): bool => $uid > 0));
        if ($publications === []) {
            return [];
        }
        $times = [];
        $merge = static function (array $rows) use (&$times): void {
            foreach ($rows as $row) {
                $publication = (int)self::scalar($row['publication'] ?? 0);
                $times[$publication] = max($times[$publication] ?? 0, (int)self::scalar($row['latest'] ?? 0));
            }
        };

        $queryBuilder = $this->usageQuery($publications);
        $expr = $queryBuilder->expr();
        $merge($queryBuilder
            ->addSelectLiteral($expr->max('r.tstamp', 'latest'))
            ->join('u', 'sys_file_reference', 'r', (string)$expr->and(
                $expr->eq('r.tablenames', $queryBuilder->quoteIdentifier('u.ref_table')),
                $expr->eq('r.uid_foreign', $queryBuilder->quoteIdentifier('u.ref_uid')),
                $expr->eq('r.fieldname', $queryBuilder->quoteIdentifier('u.ref_field')),
                $expr->eq('r.t3ver_wsid', 0),
            ))
            ->andWhere($expr->eq('u.file', 0), $expr->gt('u.ref_uid', 0))
            ->executeQuery()
            ->fetchAllAssociative());

        $queryBuilder = $this->usageQuery($publications);
        $expr = $queryBuilder->expr();
        $merge($queryBuilder
            ->addSelectLiteral($expr->max('m.tstamp', 'latest'))
            ->join('u', 'sys_file_metadata', 'm', (string)$expr->and(
                $expr->eq('m.file', $queryBuilder->quoteIdentifier('u.file')),
                $expr->eq('m.sys_language_uid', 0),
            ))
            ->andWhere($expr->gt('u.file', 0))
            ->executeQuery()
            ->fetchAllAssociative());

        $queryBuilder = $this->usageQuery($publications);
        $expr = $queryBuilder->expr();
        $gone = sprintf(
            'MAX(CASE WHEN %s IS NULL OR %s = 1 THEN 1 ELSE 0 END)',
            $queryBuilder->quoteIdentifier('f.uid'),
            $queryBuilder->quoteIdentifier('f.missing'),
        );
        $rows = $queryBuilder
            ->addSelectLiteral($expr->max('f.tstamp', 'latest'))
            ->addSelectLiteral($gone . ' AS ' . $queryBuilder->quoteIdentifier('gone'))
            ->leftJoin('u', 'sys_file', 'f', $expr->eq('f.uid', $queryBuilder->quoteIdentifier('u.file')))
            ->andWhere($expr->gt('u.file', 0))
            ->executeQuery()
            ->fetchAllAssociative();
        $merge($rows);
        foreach ($rows as $row) {
            if ((int)self::scalar($row['gone'] ?? 0) > 0) {
                $times[(int)self::scalar($row['publication'] ?? 0)] = PHP_INT_MAX;
            }
        }

        return $times;
    }

    /**
     * @param non-empty-list<int> $publications
     */
    private function usageQuery(array $publications): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(PublicationRepository::USAGE_TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder
            ->select('u.publication')
            ->from(PublicationRepository::USAGE_TABLE, 'u')
            ->where($queryBuilder->expr()->in('u.publication', $queryBuilder->createNamedParameter($publications, ArrayParameterType::INTEGER)))
            ->groupBy('u.publication');
    }

    private static function scalar(mixed $value): int|float|string|bool
    {
        return is_scalar($value) ? $value : 0;
    }
}
