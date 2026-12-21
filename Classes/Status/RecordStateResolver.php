<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Status;

use Doctrine\DBAL\ArrayParameterType;
use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Derives the state of the items of records per target, as PageStateResolver does for pages:
 * a record is "edited" when it, or a file or file reference field its item used, changed after
 * the last successful publication. Edits of records do not change the state of the pages that
 * refer to them.
 */
final readonly class RecordStateResolver
{
    public function __construct(
        private PublicationRepository $repository,
        private ConnectionPool $connectionPool,
        private FileChanges $fileChanges,
    ) {}

    /**
     * @param list<int> $uids
     * @return array<int, list<PageTargetState>> states per record uid, only for records with publications
     */
    public function forRecords(string $table, array $uids): array
    {
        $byRecord = [];
        $publicationUids = [];
        foreach ($this->repository->findForSources($table, $uids) as $publication) {
            $byRecord[$publication->source->uid][] = $publication;
            $publicationUids[] = $publication->uid;
        }
        if ($byRecord === []) {
            return [];
        }
        $modified = $this->modificationTimes($table, array_keys($byRecord));
        $fileChanges = $this->fileChanges->times($publicationUids);
        $states = [];
        foreach ($byRecord as $uid => $publications) {
            foreach ($publications as $publication) {
                $changed = max($modified[$uid] ?? 0, $fileChanges[$publication->uid] ?? 0);
                $states[$uid][] = new PageTargetState($publication, PageStateResolver::state($publication, $changed));
            }
        }

        return $states;
    }

    /**
     * The modification time of each record, from the table's tstamp field; none if it has none.
     *
     * @param list<int> $uids
     * @return array<int, int>
     */
    private function modificationTimes(string $table, array $uids): array
    {
        $field = Tca::ctrlField($table, 'tstamp');
        if ($field === null || $field === '') {
            return [];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('uid', $field)
            ->from($table)
            ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, ArrayParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAllAssociative();
        $times = [];
        foreach ($rows as $row) {
            $uid = $row['uid'] ?? 0;
            $time = $row[$field] ?? 0;
            $times[is_numeric($uid) ? (int)$uid : 0] = is_numeric($time) ? (int)$time : 0;
        }

        return $times;
    }
}
