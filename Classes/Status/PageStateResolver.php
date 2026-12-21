<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Status;

use Doctrine\DBAL\ArrayParameterType;
use Dwenzel\FortletPublisher\Publication\Publication;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use TYPO3\CMS\Core\Database\ConnectionPool;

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
        private FileChanges $fileChanges,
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
        $fileChanges = $this->fileChanges->times($publicationUids);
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

    private static function scalar(mixed $value): int|float|string|bool
    {
        return is_scalar($value) ? $value : 0;
    }
}
