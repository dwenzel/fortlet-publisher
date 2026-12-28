<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Queue;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Jobs in tx_fortletpublisher_job and their entries, one per page or record, in tx_fortletpublisher_job_entry.
 */
final readonly class QueueRepository
{
    /** values of a job's `selection`: chosen pages below its page, or chosen records of it */
    public const SELECTION_PAGES = 1;
    public const SELECTION_RECORDS = 2;

    /** Reason of entries queued because the parent of a page on the target changed */
    public const REASON_MOVED = 'moved';

    public const JOBS = 'tx_fortletpublisher_job';
    public const ENTRIES = 'tx_fortletpublisher_job_entry';

    /** Largest number of values in one IN list */
    private const CHUNK = 500;

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * Records a job with one queued entry per page. Queued entries of the same pages on the same
     * target, of earlier jobs, are cancelled: a page has at most one pending action per target.
     *
     * @param int $depth levels below the page; 0 for all levels
     * @param array<int, int> $pages level below the job's page (negative above it), by page uid
     * @param string $reason why the entries were queued without an editor asking, as `moved`
     * @param bool $selection whether the pages were chosen below the page instead of being the page with its subpages
     * @return int the job's uid
     */
    public function enqueue(
        string $site,
        string $target,
        int $page,
        int $depth,
        QueueAction $action,
        int $user,
        array $pages,
        \DateTimeImmutable $at,
        string $reason = '',
        bool $selection = false,
    ): int {
        $time = $at->getTimestamp();
        $this->cancelQueued($site, $target, array_keys($pages), $time);

        $jobs = $this->connectionPool->getConnectionForTable(self::JOBS);
        $jobs->insert(self::JOBS, [
            'site' => $site,
            'target' => $target,
            'page' => $page,
            'depth' => $depth,
            'action' => $action->value,
            'be_user' => $user,
            'created_at' => $time,
            'total' => count($pages),
            'finished_at' => $pages === [] ? $time : 0,
            'selection' => $selection ? self::SELECTION_PAGES : 0,
        ]);
        $job = (int)$jobs->lastInsertId();

        $rows = [];
        foreach ($pages as $uid => $level) {
            $rows[] = [$job, $site, $target, $uid, $level, $action->value, EntryState::Queued->value, $reason, $time];
        }
        $entries = $this->connectionPool->getConnectionForTable(self::ENTRIES);
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            $entries->bulkInsert(
                self::ENTRIES,
                $chunk,
                ['job', 'site', 'target', 'page', 'level', 'action', 'state', 'reason', 'changed_at'],
            );
        }

        return $job;
    }

    /**
     * Records a job publishing chosen records of a page or folder, with one queued entry per
     * record. Queued entries of the same records on the same target, of earlier jobs, are
     * cancelled.
     *
     * @param list<RecordReference> $records
     * @return int the job's uid
     */
    public function enqueueRecords(string $site, string $target, int $page, QueueAction $action, int $user, array $records, \DateTimeImmutable $at): int
    {
        $time = $at->getTimestamp();
        $this->cancelQueuedRecords($site, $target, $records, $time);
        $jobs = $this->connectionPool->getConnectionForTable(self::JOBS);
        $jobs->insert(self::JOBS, [
            'site' => $site,
            'target' => $target,
            'page' => $page,
            'depth' => 0,
            'action' => $action->value,
            'be_user' => $user,
            'created_at' => $time,
            'total' => 0,
            'finished_at' => $records === [] ? $time : 0,
            'selection' => self::SELECTION_RECORDS,
        ]);
        $job = (int)$jobs->lastInsertId();
        $this->appendRecords($job, $site, $target, $action, $records, $at);

        return $job;
    }

    /**
     * Adds queued entries for records to a job, for example removals of items its pages no
     * longer use, and counts them in its total.
     *
     * @param list<RecordReference> $records
     * @return list<JobEntry> the added entries
     */
    public function appendRecords(int $job, string $site, string $target, QueueAction $action, array $records, \DateTimeImmutable $at, string $reason = ''): array
    {
        if ($records === []) {
            return [];
        }
        $time = $at->getTimestamp();
        $entries = $this->connectionPool->getConnectionForTable(self::ENTRIES);
        $uids = [];
        foreach ($records as $record) {
            $entries->insert(self::ENTRIES, [
                'job' => $job,
                'site' => $site,
                'target' => $target,
                'page' => 0,
                'source_table' => $record->table,
                'source_uid' => $record->uid,
                'level' => 0,
                'action' => $action->value,
                'state' => EntryState::Queued->value,
                'reason' => $reason,
                'changed_at' => $time,
            ]);
            $uids[] = (int)$entries->lastInsertId();
        }
        $queryBuilder = $this->connectionPool->getConnectionForTable(self::JOBS)->createQueryBuilder();
        $queryBuilder
            ->update(self::JOBS)
            ->set('total', $queryBuilder->quoteIdentifier('total') . ' + ' . count($records), false)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($job, ParameterType::INTEGER)))
            ->executeStatement();
        $rows = [];
        foreach (array_chunk($uids, self::CHUNK) as $chunk) {
            $queryBuilder = $entries->createQueryBuilder();
            array_push($rows, ...$queryBuilder
                ->select('*')
                ->from(self::ENTRIES)
                ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)))
                ->orderBy('uid')
                ->executeQuery()
                ->fetchAllAssociative());
        }

        return array_map($this->entry(...), $rows);
    }

    /**
     * Queued entries of a site and target, oldest job first.
     *
     * @return list<JobEntry>
     */
    public function queued(string $site, string $target): array
    {
        $rows = $this->connectionPool->getConnectionForTable(self::ENTRIES)->select(['*'], self::ENTRIES, [
            'site' => $site,
            'target' => $target,
            'state' => EntryState::Queued->value,
        ], [], ['job' => 'ASC', 'level' => 'ASC', 'uid' => 'ASC'])->fetchAllAssociative();

        return array_map($this->entry(...), $rows);
    }

    /**
     * Sets the state of entries that are still queued, with a reason for failures. With $sent,
     * the result of a request that was sent, it also replaces a cancellation made meanwhile.
     *
     * @param list<int> $entryUids
     */
    public function mark(array $entryUids, EntryState $state, \DateTimeImmutable $at, string $reason = '', bool $sent = false): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::ENTRIES);
        foreach (array_chunk($entryUids, self::CHUNK) as $chunk) {
            $queryBuilder = $connection->createQueryBuilder();
            $queryBuilder
                ->update(self::ENTRIES)
                ->set('state', $state->value)
                ->set('reason', $reason)
                ->set('changed_at', $at->getTimestamp(), true, ParameterType::INTEGER)
                ->where(
                    $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                    $queryBuilder->expr()->in('state', $queryBuilder->createNamedParameter(
                        $sent ? [EntryState::Queued->value, EntryState::Cancelled->value] : [EntryState::Queued->value],
                        ArrayParameterType::STRING,
                    )),
                )
                ->executeStatement();
        }
    }

    /**
     * Those of the given entries that are still queued, for example not cancelled since they were read.
     *
     * @param list<int> $entryUids
     * @return list<int>
     */
    public function stillQueued(array $entryUids): array
    {
        $result = [];
        foreach (array_chunk($entryUids, self::CHUNK) as $chunk) {
            $queryBuilder = $this->connectionPool->getConnectionForTable(self::ENTRIES)->createQueryBuilder();
            $rows = $queryBuilder
                ->select('uid')
                ->from(self::ENTRIES)
                ->where(
                    $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                    $queryBuilder->expr()->eq('state', $queryBuilder->createNamedParameter(EntryState::Queued->value)),
                )
                ->executeQuery()
                ->fetchFirstColumn();
            foreach ($rows as $uid) {
                if (is_numeric($uid)) {
                    $result[] = (int)$uid;
                }
            }
        }

        return $result;
    }

    /**
     * When pages were queued because their place on a target changed, for those still queued.
     *
     * @param list<int> $pageUids
     * @return array<int, array<string, int>> time by target identifier, by page uid
     */
    public function movedSince(array $pageUids): array
    {
        $moved = [];
        $connection = $this->connectionPool->getConnectionForTable(self::ENTRIES);
        foreach (array_chunk(array_values(array_unique($pageUids)), self::CHUNK) as $chunk) {
            $queryBuilder = $connection->createQueryBuilder();
            $rows = $queryBuilder
                ->select('page', 'target', 'changed_at')
                ->from(self::ENTRIES)
                ->where(
                    $queryBuilder->expr()->eq('state', $queryBuilder->createNamedParameter(EntryState::Queued->value)),
                    $queryBuilder->expr()->eq('reason', $queryBuilder->createNamedParameter(self::REASON_MOVED)),
                    $queryBuilder->expr()->in('page', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                )
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $page = (int)self::scalar($row['page']);
                $target = (string)self::scalar($row['target']);
                $moved[$page][$target] = max($moved[$page][$target] ?? 0, (int)self::scalar($row['changed_at']));
            }
        }

        return $moved;
    }

    /**
     * The pending action per target of pages, for the page tree.
     *
     * @param list<int> $pageUids
     * @return array<int, array<string, QueueAction>> action by target identifier, by page uid
     */
    public function pendingFor(array $pageUids): array
    {
        $pending = [];
        $connection = $this->connectionPool->getConnectionForTable(self::ENTRIES);
        foreach (array_chunk(array_values(array_unique($pageUids)), self::CHUNK) as $chunk) {
            $queryBuilder = $connection->createQueryBuilder();
            $rows = $queryBuilder
                ->select('page', 'target', 'action')
                ->from(self::ENTRIES)
                ->where(
                    $queryBuilder->expr()->eq('state', $queryBuilder->createNamedParameter(EntryState::Queued->value)),
                    $queryBuilder->expr()->in('page', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                )
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $pending[(int)self::scalar($row['page'])][(string)self::scalar($row['target'])] = QueueAction::from((string)self::scalar($row['action']));
            }
        }

        return $pending;
    }

    /**
     * The pending action per target of records of one table.
     *
     * @param list<int> $uids
     * @return array<int, array<string, QueueAction>> action by target identifier, by record uid
     */
    public function pendingForRecords(string $table, array $uids): array
    {
        $pending = [];
        $connection = $this->connectionPool->getConnectionForTable(self::ENTRIES);
        foreach (array_chunk(array_values(array_unique($uids)), self::CHUNK) as $chunk) {
            $queryBuilder = $connection->createQueryBuilder();
            $rows = $queryBuilder
                ->select('source_uid', 'target', 'action')
                ->from(self::ENTRIES)
                ->where(
                    $queryBuilder->expr()->eq('state', $queryBuilder->createNamedParameter(EntryState::Queued->value)),
                    $queryBuilder->expr()->eq('source_table', $queryBuilder->createNamedParameter($table)),
                    $queryBuilder->expr()->in('source_uid', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                )
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $pending[(int)self::scalar($row['source_uid'])][(string)self::scalar($row['target'])] = QueueAction::from((string)self::scalar($row['action']));
            }
        }

        return $pending;
    }

    public function find(int $jobUid): ?Job
    {
        $row = $this->connectionPool->getConnectionForTable(self::JOBS)
            ->select(['*'], self::JOBS, ['uid' => $jobUid])
            ->fetchAssociative();

        return is_array($row) ? $this->job($row, $this->counts([$jobUid])[$jobUid] ?? []) : null;
    }

    /**
     * Jobs not finished, or finished since the given time, newest first; of one user or of all.
     *
     * @return list<Job>
     */
    public function jobs(?int $user, \DateTimeImmutable $finishedSince): array
    {
        $queryBuilder = $this->connectionPool->getConnectionForTable(self::JOBS)->createQueryBuilder();
        $expr = $queryBuilder->expr();
        $queryBuilder
            ->select('*')
            ->from(self::JOBS)
            ->where($expr->or(
                $expr->eq('finished_at', 0),
                $expr->gte('finished_at', $queryBuilder->createNamedParameter($finishedSince->getTimestamp(), ParameterType::INTEGER)),
            ))
            ->orderBy('uid', 'DESC');
        if ($user !== null) {
            $queryBuilder->andWhere($expr->eq('be_user', $queryBuilder->createNamedParameter($user, ParameterType::INTEGER)));
        }
        $rows = $queryBuilder->executeQuery()->fetchAllAssociative();
        $counts = $this->counts(array_map(static fn(array $row): int => (int)self::scalar($row['uid']), $rows));

        return array_map(fn(array $row): Job => $this->job($row, $counts[(int)self::scalar($row['uid'])] ?? []), $rows);
    }

    /**
     * Failed entries of a job, in page order.
     *
     * @return list<JobEntry>
     */
    public function failures(int $jobUid): array
    {
        $rows = $this->connectionPool->getConnectionForTable(self::ENTRIES)->select(['*'], self::ENTRIES, [
            'job' => $jobUid,
            'state' => EntryState::Failed->value,
        ], [], ['level' => 'ASC', 'uid' => 'ASC'])->fetchAllAssociative();

        return array_map($this->entry(...), $rows);
    }

    /**
     * Cancels the job's entries not yet sent and finishes it.
     */
    public function cancel(int $jobUid, \DateTimeImmutable $at): void
    {
        $time = $at->getTimestamp();
        $this->connectionPool->getConnectionForTable(self::ENTRIES)->update(
            self::ENTRIES,
            ['state' => EntryState::Cancelled->value, 'changed_at' => $time],
            ['job' => $jobUid, 'state' => EntryState::Queued->value],
        );
        $jobs = $this->connectionPool->getConnectionForTable(self::JOBS);
        $jobs->update(self::JOBS, ['cancelled_at' => $time], ['uid' => $jobUid]);
        $jobs->update(self::JOBS, ['finished_at' => $time], ['uid' => $jobUid, 'finished_at' => 0]);
    }

    /**
     * Sets the finished time of the unfinished jobs of a site and target without queued entries.
     *
     * @return int number of jobs finished
     */
    public function finish(string $site, string $target, \DateTimeImmutable $at): int
    {
        $jobs = $this->connectionPool->getConnectionForTable(self::JOBS);
        $open = $jobs->select(['uid'], self::JOBS, ['site' => $site, 'target' => $target, 'finished_at' => 0])->fetchFirstColumn();
        $finished = 0;
        foreach ($open as $uid) {
            $queued = $this->connectionPool->getConnectionForTable(self::ENTRIES)
                ->count('uid', self::ENTRIES, ['job' => (int)self::scalar($uid), 'state' => EntryState::Queued->value]);
            if ($queued === 0) {
                $jobs->update(self::JOBS, ['finished_at' => $at->getTimestamp()], ['uid' => (int)self::scalar($uid)]);
                $finished++;
            }
        }

        return $finished;
    }

    /**
     * Deletes jobs finished before the given time, with their entries.
     *
     * @return int number of jobs deleted
     */
    public function deleteFinishedBefore(\DateTimeImmutable $before): int
    {
        $jobs = $this->connectionPool->getConnectionForTable(self::JOBS);
        $queryBuilder = $jobs->createQueryBuilder();
        $uids = array_map(static fn(mixed $uid): int => (int)self::scalar($uid), $queryBuilder
            ->select('uid')
            ->from(self::JOBS)
            ->where(
                $queryBuilder->expr()->gt('finished_at', 0),
                $queryBuilder->expr()->lt('finished_at', $queryBuilder->createNamedParameter($before->getTimestamp(), ParameterType::INTEGER)),
            )
            ->executeQuery()
            ->fetchFirstColumn());
        foreach ($uids as $uid) {
            $this->connectionPool->getConnectionForTable(self::ENTRIES)->delete(self::ENTRIES, ['job' => $uid]);
            $jobs->delete(self::JOBS, ['uid' => $uid]);
        }

        return count($uids);
    }

    /**
     * @param list<int> $pageUids
     */
    private function cancelQueued(string $site, string $target, array $pageUids, int $time): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::ENTRIES);
        foreach (array_chunk($pageUids, self::CHUNK) as $chunk) {
            $queryBuilder = $connection->createQueryBuilder();
            $expr = $queryBuilder->expr();
            $queryBuilder
                ->update(self::ENTRIES)
                ->set('state', EntryState::Cancelled->value)
                ->set('changed_at', $time, true, ParameterType::INTEGER)
                ->where(
                    $expr->eq('site', $queryBuilder->createNamedParameter($site)),
                    $expr->eq('target', $queryBuilder->createNamedParameter($target)),
                    $expr->eq('state', $queryBuilder->createNamedParameter(EntryState::Queued->value)),
                    $expr->in('page', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                )
                ->executeStatement();
        }
    }

    /**
     * @param list<RecordReference> $records
     */
    private function cancelQueuedRecords(string $site, string $target, array $records, int $time): void
    {
        $byTable = [];
        foreach ($records as $record) {
            $byTable[$record->table][] = $record->uid;
        }
        $connection = $this->connectionPool->getConnectionForTable(self::ENTRIES);
        foreach ($byTable as $table => $uids) {
            foreach (array_chunk($uids, self::CHUNK) as $chunk) {
                $queryBuilder = $connection->createQueryBuilder();
                $expr = $queryBuilder->expr();
                $queryBuilder
                    ->update(self::ENTRIES)
                    ->set('state', EntryState::Cancelled->value)
                    ->set('changed_at', $time, true, ParameterType::INTEGER)
                    ->where(
                        $expr->eq('site', $queryBuilder->createNamedParameter($site)),
                        $expr->eq('target', $queryBuilder->createNamedParameter($target)),
                        $expr->eq('state', $queryBuilder->createNamedParameter(EntryState::Queued->value)),
                        $expr->eq('source_table', $queryBuilder->createNamedParameter($table)),
                        $expr->in('source_uid', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                    )
                    ->executeStatement();
            }
        }
    }

    /**
     * @param list<int> $jobUids
     * @return array<int, array<value-of<EntryState>, int>> number of entries per state, by job
     */
    private function counts(array $jobUids): array
    {
        $counts = [];
        $connection = $this->connectionPool->getConnectionForTable(self::ENTRIES);
        foreach (array_chunk($jobUids, self::CHUNK) as $chunk) {
            $queryBuilder = $connection->createQueryBuilder();
            $rows = $queryBuilder
                ->select('job', 'state')
                ->addSelectLiteral('COUNT(*) AS ' . $queryBuilder->quoteIdentifier('entries'))
                ->from(self::ENTRIES)
                ->where($queryBuilder->expr()->in('job', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)))
                ->groupBy('job', 'state')
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $state = EntryState::tryFrom((string)self::scalar($row['state']));
                if ($state !== null) {
                    $counts[(int)self::scalar($row['job'])][$state->value] = (int)self::scalar($row['entries']);
                }
            }
        }

        return $counts;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<value-of<EntryState>, int> $counts
     */
    private function job(array $row, array $counts): Job
    {
        return new Job(
            (int)self::scalar($row['uid'] ?? 0),
            (string)self::scalar($row['site'] ?? ''),
            (string)self::scalar($row['target'] ?? ''),
            (int)self::scalar($row['page'] ?? 0),
            (int)self::scalar($row['depth'] ?? 0),
            QueueAction::tryFrom((string)self::scalar($row['action'] ?? '')) ?? QueueAction::Publish,
            (int)self::scalar($row['be_user'] ?? 0),
            self::time($row['created_at'] ?? 0) ?? new \DateTimeImmutable('@0'),
            self::time($row['finished_at'] ?? 0),
            self::time($row['cancelled_at'] ?? 0),
            (int)self::scalar($row['total'] ?? 0),
            $counts,
            (int)self::scalar($row['selection'] ?? 0) === self::SELECTION_PAGES,
            (int)self::scalar($row['selection'] ?? 0) === self::SELECTION_RECORDS,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function entry(array $row): JobEntry
    {
        return new JobEntry(
            (int)self::scalar($row['uid'] ?? 0),
            (int)self::scalar($row['job'] ?? 0),
            (string)self::scalar($row['site'] ?? ''),
            (string)self::scalar($row['target'] ?? ''),
            (int)self::scalar($row['page'] ?? 0),
            (int)self::scalar($row['level'] ?? 0),
            QueueAction::tryFrom((string)self::scalar($row['action'] ?? '')) ?? QueueAction::Publish,
            EntryState::tryFrom((string)self::scalar($row['state'] ?? '')) ?? EntryState::Queued,
            (string)self::scalar($row['reason'] ?? ''),
            self::time($row['changed_at'] ?? 0),
            (string)self::scalar($row['source_table'] ?? ''),
            (int)self::scalar($row['source_uid'] ?? 0),
        );
    }

    private static function time(mixed $value): ?\DateTimeImmutable
    {
        $timestamp = (int)self::scalar($value);

        return $timestamp > 0 ? new \DateTimeImmutable('@' . $timestamp) : null;
    }

    private static function scalar(mixed $value): string|int|float|bool
    {
        return is_scalar($value) ? $value : '';
    }
}
