<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Queue;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\Violation;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\FileDigests;
use Dwenzel\FortletPublisher\Mapping\FileUsage;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\ItemMapper;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Publication\ReferencedItems;
use Dwenzel\FortletPublisher\Publication\UnusedItems;
use Dwenzel\FortletPublisher\Queue\EntryState;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use Dwenzel\FortletPublisher\Queue\QueueSender;
use Dwenzel\FortletPublisher\Scheduling\RunReport;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Tests\Support\RecordingPageMapper;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class QueueSenderTest extends FunctionalTestCase
{
    private const NAMESPACE = '3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10';
    /** before the start time of the page "Campaign" (300) */
    private const NOW = 1776254400;

    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    private FakeTargetClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/subtree.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/time-windows.csv');
        $this->client = new FakeTargetClient();
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . self::NOW)));
    }

    private function target(): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    /**
     * @param positive-int $batchSize
     */
    private function send(int $batchSize = 50): RunReport
    {
        $sender = new QueueSender(
            $this->get(QueueRepository::class),
            $this->mapper ?? $this->get(PageMapper::class),
            new Publisher($this->client, $this->get(PublicationRepository::class), new CanonicalJson(), $this->get(Context::class), new FileUploader($this->client, $this->get(FileDigests::class))),
            $this->get(PublicationRepository::class),
            $this->get(TargetRegistry::class),
            $this->get(FortletIdGenerator::class),
            new CanonicalJson(),
            $this->get(Context::class),
            $this->get(ReferencedItems::class),
            $this->get(UnusedItems::class),
            $this->get(ItemMapper::class),
        );
        $report = new RunReport($this->target());
        $sender->send($this->target(), $report, $batchSize);

        return $report;
    }

    /**
     * @param array<int, int> $pages
     */
    private function enqueue(QueueAction $action, array $pages): int
    {
        return $this->get(QueueRepository::class)->enqueue('main', 'preview', (int)array_key_first($pages), 0, $action, 1, $pages, new \DateTimeImmutable('@' . (self::NOW - 600)));
    }

    private function id(int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, 'pages', $uid);
    }

    private function published(int $uid, string $checksum = 'sent'): void
    {
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('pages', $uid), $this->target(), $this->id($uid), PublicationKind::Page, $checksum, new \DateTimeImmutable('@' . (self::NOW - 3600)));
    }

    /**
     * @return list<array{string, string}>
     */
    private function requests(): array
    {
        return array_map(static fn(array $request): array => [$request[0], $request[2]], $this->client->requests);
    }

    private function job(int $uid): \Dwenzel\FortletPublisher\Queue\Job
    {
        $job = $this->get(QueueRepository::class)->find($uid);
        self::assertNotNull($job);

        return $job;
    }

    private ?PageMapper $mapper = null;

    #[Test]
    public function pagesAreMappedForTheTargetTheyAreSentTo(): void
    {
        $this->mapper = new RecordingPageMapper($this->get(PageMapper::class));
        $this->enqueue(QueueAction::Publish, [500 => 0]);

        $this->send();

        self::assertSame([[500, 'preview']], $this->mapper->mapped);
    }

    #[Test]
    public function jobIsSentInBatchesPagesAboveFirst(): void
    {
        $rows = [];
        foreach (range(1000, 1119) as $uid) {
            $rows[] = [$uid, 500, 'Page ' . $uid, '/services/page-' . $uid, 1];
        }
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->bulkInsert('pages', $rows, ['uid', 'pid', 'title', 'slug', 'doktype']);
        $pages = [500 => 0] + array_fill_keys(range(1000, 1118), 1);
        $job = $this->enqueue(QueueAction::Publish, $pages);

        $report = $this->send();

        self::assertSame(3, $this->client->batches);
        self::assertSame(['batch:publishPage', $this->id(500)], $this->requests()[0]);
        self::assertSame(120, $report->queueSent);
        self::assertSame(120, $this->job($job)->count(EntryState::Sent));
        self::assertTrue($this->job($job)->isFinished());
        self::assertTrue($this->get(PublicationRepository::class)->find(new RecordReference('pages', 1118), 'preview')?->isPublished());
    }

    #[Test]
    public function jobCancelledDuringTheRunStopsWithTheNextBatch(): void
    {
        $rows = [];
        foreach (range(1000, 1119) as $uid) {
            $rows[] = [$uid, 500, 'Page ' . $uid, '/services/page-' . $uid, 1];
        }
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->bulkInsert('pages', $rows, ['uid', 'pid', 'title', 'slug', 'doktype']);
        $job = $this->enqueue(QueueAction::Publish, [500 => 0] + array_fill_keys(range(1000, 1118), 1));
        $queue = $this->get(QueueRepository::class);
        $this->client->afterBatch = static fn() => $queue->cancel($job, new \DateTimeImmutable('@' . self::NOW));

        $report = $this->send();

        self::assertSame(1, $this->client->batches);
        self::assertSame(50, $report->queueSent);
        self::assertSame([50, 70], [$this->job($job)->count(EntryState::Sent), $this->job($job)->count(EntryState::Cancelled)]);
        self::assertFalse($this->get(PublicationRepository::class)->find(new RecordReference('pages', 1118), 'preview')?->isPublished() ?? false);
    }

    #[Test]
    public function unchangedPageIsNotSentAgain(): void
    {
        $this->published(501, (new CanonicalJson())->checksum($this->get(PageMapper::class)->map(501)->document));
        $job = $this->enqueue(QueueAction::Publish, [501 => 0]);

        $report = $this->send();

        self::assertSame([], $this->client->requests);
        self::assertSame(1, $report->queueSent);
        self::assertSame(1, $this->job($job)->count(EntryState::Sent));
    }

    #[Test]
    public function sentPageRecordsItsFiles(): void
    {
        $this->mapper = new RecordingPageMapper($this->get(PageMapper::class));
        $this->mapper->files = new FileUsage([3], [['tt_content', 12, 'image']]);
        $this->enqueue(QueueAction::Publish, [500 => 0]);

        $this->send();

        self::assertEquals(new FileUsage([3], [['tt_content', 12, 'image']]), $this->get(PublicationRepository::class)->usageOf(new RecordReference('pages', 500), 'preview'));
    }

    #[Test]
    public function unchangedPageIsConfirmedWithItsFiles(): void
    {
        $this->published(501, (new CanonicalJson())->checksum($this->get(PageMapper::class)->map(501)->document));
        $this->mapper = new RecordingPageMapper($this->get(PageMapper::class));
        $this->mapper->files = new FileUsage([4]);
        $this->enqueue(QueueAction::Publish, [501 => 0]);

        $this->send();

        $publication = $this->get(PublicationRepository::class)->find(new RecordReference('pages', 501), 'preview');
        self::assertSame([], $this->client->requests);
        self::assertNotNull($publication);
        self::assertSame(self::NOW - 3600, $publication->publishedAt?->getTimestamp());
        self::assertSame(self::NOW, $publication->confirmedAt?->getTimestamp());
        self::assertSame([4], $this->get(PublicationRepository::class)->usageOf(new RecordReference('pages', 501), 'preview')->files);
    }

    #[Test]
    public function pageHiddenAfterEnqueueingFails(): void
    {
        $job = $this->enqueue(QueueAction::Publish, [500 => 0, 501 => 1]);
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['hidden' => 1], ['uid' => 501]);

        $report = $this->send();

        self::assertSame([['batch:publishPage', $this->id(500)]], $this->requests());
        self::assertSame([1, 1], [$this->job($job)->count(EntryState::Sent), $this->job($job)->count(EntryState::Failed)]);
        $failures = $this->get(QueueRepository::class)->failures($job);
        self::assertStringContainsString('Hidden pages are not published', $failures[0]->reason);
        self::assertSame(1, $report->queueFailed);
        self::assertTrue($report->hasFailures());
    }

    #[Test]
    public function pageStartingLaterWaits(): void
    {
        $job = $this->enqueue(QueueAction::Publish, [300 => 0]);

        $this->send();

        self::assertSame([], $this->client->requests);
        self::assertSame(1, $this->job($job)->count(EntryState::Sent));
        self::assertTrue($this->get(PublicationRepository::class)->find(new RecordReference('pages', 300), 'preview')?->isWaiting());
    }

    #[Test]
    public function rejectedEntryFailsAndTheOthersAreSent(): void
    {
        $job = $this->enqueue(QueueAction::Publish, [500 => 0, 501 => 1]);
        $this->client->willAnswer(Outcome::success(201), Outcome::rejected(400, 'Invalid page'));

        $report = $this->send();

        self::assertCount(2, $this->client->requests);
        self::assertSame([1, 1], [$this->job($job)->count(EntryState::Sent), $this->job($job)->count(EntryState::Failed)]);
        self::assertSame('rejected: Invalid page', $this->get(QueueRepository::class)->failures($job)[0]->reason);
        self::assertSame(['"Offer" (501)', 'rejected: Invalid page'], $report->failures[0]);
    }

    #[Test]
    public function reasonOfARejectedEntryNamesTheViolations(): void
    {
        $job = $this->enqueue(QueueAction::Publish, [501 => 0]);
        $this->client->willAnswer(Outcome::rejected(400, 'Invalid page', [new Violation('/parent', 'parent page is not stored')]));

        $this->send();

        self::assertSame(
            'rejected: Invalid page [/parent: parent page is not stored]',
            $this->get(QueueRepository::class)->failures($job)[0]->reason,
        );
        self::assertEquals(
            [new Violation('/parent', 'parent page is not stored')],
            $this->get(PublicationRepository::class)->find(new RecordReference('pages', 501), 'preview')?->failureViolations,
        );
    }

    #[Test]
    public function unreachableTargetLeavesTheEntriesForTheNextRun(): void
    {
        $job = $this->enqueue(QueueAction::Publish, [500 => 0, 501 => 1, 504 => 2]);
        $this->client->batchFailures = [Outcome::failed(null, 'Target "preview" could not be reached')];

        $report = $this->send(2);

        self::assertTrue($report->requestFailed);
        self::assertSame(1, $this->client->batches, 'no further batch after a failed request');
        self::assertSame(3, $this->job($job)->count(EntryState::Queued));
        self::assertFalse($this->job($job)->isFinished());

        $this->client->requests = [];
        $second = $this->send(2);

        self::assertFalse($second->requestFailed);
        self::assertSame([['batch:publishPage', $this->id(500)], ['batch:publishPage', $this->id(501)], ['batch:publishPage', $this->id(504)]], $this->requests());
        self::assertSame(3, $this->job($job)->count(EntryState::Sent));
    }

    #[Test]
    public function removalJobRemovesThePagesBelowFirst(): void
    {
        $this->published(500);
        $this->published(501);
        $this->published(504);
        $this->get(PublicationRepository::class)->recordWait(new RecordReference('pages', 507), $this->target(), $this->id(507), PublicationKind::Page, new \DateTimeImmutable('@' . (self::NOW + 3600)));
        $job = $this->enqueue(QueueAction::Remove, [500 => 0, 501 => 1, 504 => 2, 507 => 3]);

        $this->send();

        self::assertSame([['batch:removePage', $this->id(504)], ['batch:removePage', $this->id(501)], ['batch:removePage', $this->id(500)]], $this->requests());
        self::assertSame(4, $this->job($job)->count(EntryState::Sent));
        foreach ([500, 501, 504, 507] as $uid) {
            self::assertNull($this->get(PublicationRepository::class)->find(new RecordReference('pages', $uid), 'preview'), 'record of ' . $uid);
        }
    }

    #[Test]
    public function oldFinishedJobsAreDeleted(): void
    {
        $queue = $this->get(QueueRepository::class);
        $old = $queue->enqueue('main', 'preview', 501, 0, QueueAction::Publish, 1, [501 => 0], new \DateTimeImmutable('@' . (self::NOW - 40 * 86400)));
        $queue->cancel($old, new \DateTimeImmutable('@' . (self::NOW - 35 * 86400)));

        $this->send();

        self::assertNull($queue->find($old));
    }
}
