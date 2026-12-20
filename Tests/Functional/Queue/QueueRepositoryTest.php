<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Queue;

use Dwenzel\FortletPublisher\Queue\EntryState;
use Dwenzel\FortletPublisher\Queue\JobEntry;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class QueueRepositoryTest extends FunctionalTestCase
{
    private const NOW = 1797000000;

    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    private QueueRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = $this->get(QueueRepository::class);
    }

    private static function at(int $offset = 0): \DateTimeImmutable
    {
        return new \DateTimeImmutable('@' . (self::NOW + $offset));
    }

    /**
     * @param list<JobEntry> $entries
     * @return list<int>
     */
    private static function pages(array $entries): array
    {
        return array_map(static fn(JobEntry $entry): int => $entry->page, $entries);
    }

    #[Test]
    public function jobIsRecordedWithOneQueuedEntryPerPage(): void
    {
        $uid = $this->repository->enqueue('main', 'preview', 10, 2, QueueAction::Publish, 3, [10 => 0, 11 => 1, 12 => 2], self::at());

        $job = $this->repository->find($uid);
        self::assertNotNull($job);
        self::assertSame(['main', 'preview', 10, 2, QueueAction::Publish, 3, 3], [$job->site, $job->target, $job->page, $job->depth, $job->action, $job->user, $job->total]);
        self::assertSame(3, $job->count(EntryState::Queued));
        self::assertFalse($job->isFinished());
        self::assertSame([10, 11, 12], self::pages($this->repository->queued('main', 'preview')));
        self::assertSame([], $this->repository->queued('main', 'production'));
        self::assertSame([], $this->repository->queued('other', 'preview'));
    }

    #[Test]
    public function laterJobReplacesThePendingEntryOfAPageOnTheSameTarget(): void
    {
        $first = $this->repository->enqueue('main', 'preview', 10, 1, QueueAction::Publish, 3, [10 => 0, 11 => 1], self::at());
        $this->repository->enqueue('main', 'production', 11, 0, QueueAction::Publish, 3, [11 => 0], self::at(10));
        $this->repository->enqueue('main', 'preview', 11, 0, QueueAction::Remove, 3, [11 => 0], self::at(20));

        $queued = $this->repository->queued('main', 'preview');
        self::assertSame([10, 11], self::pages($queued));
        self::assertSame([QueueAction::Publish, QueueAction::Remove], array_map(static fn(JobEntry $entry): QueueAction => $entry->action, $queued));
        self::assertSame(1, $this->repository->find($first)?->count(EntryState::Cancelled));
        self::assertSame([11], self::pages($this->repository->queued('main', 'production')), 'other target untouched');
        self::assertSame(
            [10 => ['preview' => QueueAction::Publish], 11 => ['production' => QueueAction::Publish, 'preview' => QueueAction::Remove]],
            $this->repository->pendingFor([10, 11, 12]),
        );
    }

    #[Test]
    public function entriesAreMarkedAndFailuresListed(): void
    {
        $uid = $this->repository->enqueue('main', 'preview', 10, 1, QueueAction::Publish, 3, [10 => 0, 11 => 1, 12 => 1], self::at());
        [$first, $second, $third] = $this->repository->queued('main', 'preview');

        $this->repository->mark([$first->uid, $second->uid], EntryState::Sent, self::at(60));
        $this->repository->mark([$third->uid], EntryState::Failed, self::at(60), 'Hidden pages are not published.');

        $job = $this->repository->find($uid);
        self::assertSame([2, 1, 0], [$job?->count(EntryState::Sent), $job?->count(EntryState::Failed), $job?->count(EntryState::Queued)]);
        $failures = $this->repository->failures($uid);
        self::assertSame([12], self::pages($failures));
        self::assertSame('Hidden pages are not published.', $failures[0]->reason);
        self::assertSame([], $this->repository->pendingFor([10, 11, 12]));
    }

    #[Test]
    public function jobsWithoutQueuedEntriesAreFinished(): void
    {
        $done = $this->repository->enqueue('main', 'preview', 10, 0, QueueAction::Publish, 3, [10 => 0], self::at());
        $open = $this->repository->enqueue('main', 'preview', 20, 0, QueueAction::Publish, 3, [20 => 0], self::at());
        $this->repository->mark([$this->repository->queued('main', 'preview')[0]->uid], EntryState::Sent, self::at(60));

        self::assertSame(1, $this->repository->finish('main', 'preview', self::at(60)));

        self::assertTrue($this->repository->find($done)?->isFinished());
        self::assertFalse($this->repository->find($open)?->isFinished());
    }

    #[Test]
    public function cancellingDropsWhatIsNotYetSent(): void
    {
        $uid = $this->repository->enqueue('main', 'preview', 10, 1, QueueAction::Publish, 3, [10 => 0, 11 => 1, 12 => 1], self::at());
        $this->repository->mark([$this->repository->queued('main', 'preview')[0]->uid], EntryState::Sent, self::at(60));

        $this->repository->cancel($uid, self::at(120));

        $job = $this->repository->find($uid);
        self::assertSame([1, 2, 0], [$job?->count(EntryState::Sent), $job?->count(EntryState::Cancelled), $job?->count(EntryState::Queued)]);
        self::assertNotNull($job?->cancelledAt);
        self::assertTrue($job->isFinished());
        self::assertSame([], $this->repository->queued('main', 'preview'));
    }

    #[Test]
    public function jobsAreListedPerUserAndRecentlyFinished(): void
    {
        $old = $this->repository->enqueue('main', 'preview', 10, 0, QueueAction::Publish, 3, [10 => 0], self::at(-200000));
        $this->repository->cancel($old, self::at(-100000));
        $mine = $this->repository->enqueue('main', 'preview', 20, 0, QueueAction::Publish, 3, [20 => 0], self::at());
        $other = $this->repository->enqueue('main', 'preview', 30, 0, QueueAction::Remove, 4, [30 => 0], self::at(10));

        $uids = static fn(array $jobs): array => array_map(static fn($job): int => $job->uid, $jobs);
        self::assertSame([$mine], $uids($this->repository->jobs(3, self::at(-86400))));
        self::assertSame([$other, $mine], $uids($this->repository->jobs(null, self::at(-86400))));
        self::assertSame([$other, $mine, $old], $uids($this->repository->jobs(null, self::at(-150000))));
    }

    #[Test]
    public function oldFinishedJobsAreDeletedWithTheirEntries(): void
    {
        $old = $this->repository->enqueue('main', 'preview', 10, 0, QueueAction::Publish, 3, [10 => 0], self::at(-3000000));
        $this->repository->cancel($old, self::at(-2700000));
        $open = $this->repository->enqueue('main', 'preview', 20, 0, QueueAction::Publish, 3, [20 => 0], self::at(-3000000));

        self::assertSame(1, $this->repository->deleteFinishedBefore(self::at(-2592000)));

        self::assertNull($this->repository->find($old));
        self::assertNotNull($this->repository->find($open));
        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable(QueueRepository::ENTRIES)->count('uid', QueueRepository::ENTRIES, ['job' => $old]));
    }

    #[Test]
    public function manyPagesAreStoredInChunks(): void
    {
        $pages = array_fill_keys(range(1000, 2299), 3);

        $uid = $this->repository->enqueue('main', 'preview', 1000, 0, QueueAction::Publish, 3, $pages, self::at());

        $job = $this->repository->find($uid);
        self::assertSame(1300, $job?->count(EntryState::Queued));
        $this->repository->enqueue('main', 'preview', 1000, 0, QueueAction::Remove, 3, $pages, self::at(10));
        $replaced = $this->repository->find($uid);
        self::assertSame(1300, $replaced?->count(EntryState::Cancelled));
    }
}
