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
 * A page is "edited" when it was saved after its last successful
 * publication, and "failed" when the last attempt on the target failed.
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
        foreach ($this->repository->findForSources('pages', $uids) as $publication) {
            $byPage[$publication->source->uid][] = $publication;
        }
        if ($byPage === []) {
            return [];
        }
        $modified = $this->modificationTimes(array_keys($byPage));
        $states = [];
        foreach ($byPage as $uid => $publications) {
            foreach ($publications as $publication) {
                $states[$uid][] = new PageTargetState($publication, self::state($publication, $modified[$uid] ?? 0));
            }
        }

        return $states;
    }

    public static function state(Publication $publication, int $modified): TargetState
    {
        if ($publication->hasFailure()) {
            return TargetState::Failed;
        }
        if ($publication->publishedAt === null) {
            return TargetState::NotPublished;
        }

        return $modified > $publication->publishedAt->getTimestamp() ? TargetState::Edited : TargetState::Published;
    }

    /**
     * @param list<int> $uids
     * @return array<int, int>
     */
    private function modificationTimes(array $uids): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('uid', 'tstamp')
            ->from('pages')
            ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, ArrayParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAllAssociative();
        $times = [];
        foreach ($rows as $row) {
            $times[(int)self::scalar($row['uid'] ?? 0)] = (int)self::scalar($row['tstamp'] ?? 0);
        }

        return $times;
    }

    private static function scalar(mixed $value): int|float|string|bool
    {
        return is_scalar($value) ? $value : 0;
    }
}
