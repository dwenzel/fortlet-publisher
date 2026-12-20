<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Status;

use Doctrine\DBAL\ArrayParameterType;
use Dwenzel\FortletPublisher\Publication\Publication;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

/**
 * Derives the state of pages per target from the publication records and
 * the pages' modification time: no mapping and no requests to targets.
 *
 * A page is "edited" when it or one of its content elements was saved after
 * its last successful publication, and "failed" when the last attempt on the
 * target failed.
 */
final readonly class PageStateResolver
{
    public function __construct(
        private PublicationRepository $repository,
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * @param list<int> $uids
     * @return array<int, list<PageTargetState>> states per page uid, only for pages with records
     */
    public function forPages(array $uids): array
    {
        $byPage = [];
        $publicationUids = [];
        foreach ($this->repository->findForSources('pages', $uids) as $publication) {
            $byPage[$publication->source->uid][] = $publication;
            $publicationUids[] = $publication->uid;
        }
        if ($byPage === []) {
            return [];
        }
        $modified = $this->modificationTimes(array_keys($byPage));
        $fileChanges = $this->fileChangeTimes($publicationUids);
        $states = [];
        foreach ($byPage as $uid => $publications) {
            foreach ($publications as $publication) {
                $changed = max($modified[$uid] ?? 0, $fileChanges[$publication->uid] ?? 0);
                $states[$uid][] = new PageTargetState($publication, self::state($publication, $changed));
            }
        }

        return $states;
    }

    public static function state(Publication $publication, int $modified): TargetState
    {
        if ($publication->hasFailure()) {
            return TargetState::Failed;
        }
        $since = $publication->currentSince();
        if ($since === null) {
            return TargetState::NotPublished;
        }

        return $modified > $since->getTimestamp() ? TargetState::Edited : TargetState::Published;
    }

    /**
     * Latest change per page: the page itself or any of its content elements in
     * the default language, including deleted and nested ones.
     *
     * @param list<int> $uids
     * @return array<int, int>
     */
    private function modificationTimes(array $uids): array
    {
        $times = [];
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('uid', 'tstamp')
            ->from('pages')
            ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, ArrayParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAllAssociative();
        foreach ($rows as $row) {
            $times[(int)self::scalar($row['uid'] ?? 0)] = (int)self::scalar($row['tstamp'] ?? 0);
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()->removeAll();
        $expr = $queryBuilder->expr();
        $rows = $queryBuilder
            ->select('pid')
            ->addSelectLiteral($expr->max('tstamp', 'latest'))
            ->from('tt_content')
            ->where(
                $expr->in('pid', $queryBuilder->createNamedParameter($uids, ArrayParameterType::INTEGER)),
                $expr->eq('t3ver_wsid', 0),
                $expr->in('sys_language_uid', $queryBuilder->createNamedParameter([0, -1], ArrayParameterType::INTEGER)),
            )
            ->groupBy('pid')
            ->executeQuery()
            ->fetchAllAssociative();
        foreach ($rows as $row) {
            $pid = (int)self::scalar($row['pid'] ?? 0);
            $times[$pid] = max($times[$pid] ?? 0, (int)self::scalar($row['latest'] ?? 0));
        }

        return $times;
    }

    /**
     * Latest change per publication of the files and file reference fields it used:
     * references of the recorded fields (including deleted ones), the default-language
     * metadata of the recorded files and the files themselves. A recorded file that is
     * gone or missing counts as changed now.
     *
     * @param list<int> $publications
     * @return array<int, int>
     */
    private function fileChangeTimes(array $publications): array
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
