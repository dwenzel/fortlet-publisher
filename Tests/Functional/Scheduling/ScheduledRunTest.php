<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Scheduling;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\FileDigests;
use Dwenzel\FortletPublisher\Mapping\FileUsage;
use Dwenzel\FortletPublisher\Mapping\PageChainReader;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\ItemMapper;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Publication\ReferencedItems;
use Dwenzel\FortletPublisher\Publication\UnusedItems;
use Dwenzel\FortletPublisher\Publication\TranslationPlaces;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use Dwenzel\FortletPublisher\Queue\QueueSender;
use Dwenzel\FortletPublisher\Scheduling\DueSelector;
use Dwenzel\FortletPublisher\Scheduling\GoneItems;
use Dwenzel\FortletPublisher\Scheduling\RunReport;
use Dwenzel\FortletPublisher\Scheduling\ScheduledRun;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Tests\Support\RecordingPageMapper;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ScheduledRunTest extends FunctionalTestCase
{
    private const NAMESPACE = '3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10';
    /** 15 April 2026, 12:00 UTC: the first run */
    private const FIRST_RUN = 1776254400;
    /** start time of "Campaign" (300) and "Teaser" (305) */
    private const STARTS_AT = 1776672000;
    /** a run after STARTS_AT */
    private const LATER = 1776672300;

    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    private FakeTargetClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/time-windows.csv');
        $this->client = new FakeTargetClient();
        $this->at(self::FIRST_RUN);
    }

    private function at(int $timestamp): void
    {
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . $timestamp)));
    }

    private function site(): Site
    {
        return $this->get(SiteFinder::class)->getSiteByIdentifier('main');
    }

    private function target(): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    private function id(int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, 'pages', $uid);
    }

    private function scheduledRun(?ExtensionConfiguration $configuration = null): RunReport
    {
        $publisher = new Publisher($this->client, $this->get(PublicationRepository::class), new CanonicalJson(), $this->get(Context::class), new FileUploader($this->client, $this->get(FileDigests::class)));
        $run = new ScheduledRun(
            $this->get(DueSelector::class),
            $this->mapper ?? $this->get(PageMapper::class),
            $publisher,
            $this->get(PublicationRepository::class),
            $this->get(PageChainReader::class),
            new CanonicalJson(),
            $this->get(Registry::class),
            $this->get(LockFactory::class),
            $configuration ?? $this->get(ExtensionConfiguration::class),
            $this->get(Context::class),
            new QueueSender(
                $this->get(QueueRepository::class),
                $this->mapper ?? $this->get(PageMapper::class),
                $publisher,
                $this->get(PublicationRepository::class),
                $this->get(TargetRegistry::class),
                $this->get(FortletIdGenerator::class),
                new CanonicalJson(),
                $this->get(Context::class),
                $this->get(ReferencedItems::class),
                $this->get(UnusedItems::class),
                $this->get(ItemMapper::class),
            ),
            $this->get(ReferencedItems::class),
            $this->get(GoneItems::class),
            $this->get(TranslationPlaces::class),
            $this->get(UnusedItems::class),
        );

        return $run->run($this->site(), $this->target());
    }

    private function published(int $uid, string $checksum = 'sent'): void
    {
        $this->get(PublicationRepository::class)->recordSuccess(
            new RecordReference('pages', $uid),
            $this->target(),
            $this->id($uid),
            PublicationKind::Page,
            $checksum,
            new \DateTimeImmutable('@' . (self::FIRST_RUN - 3600)),
        );
    }

    private function waiting(int $uid, int $until): void
    {
        $this->get(PublicationRepository::class)->recordWait(
            new RecordReference('pages', $uid),
            $this->target(),
            $this->id($uid),
            PublicationKind::Page,
            new \DateTimeImmutable('@' . $until),
        );
    }

    /**
     * @param array<string, int|string> $values
     */
    private function updatePage(int $uid, array $values): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', $values, ['uid' => $uid]);
    }

    private function record(int $uid): ?\Dwenzel\FortletPublisher\Publication\Publication
    {
        return $this->get(PublicationRepository::class)->find(new RecordReference('pages', $uid), 'preview');
    }

    /**
     * @return list<array{string, string}> operation and id of each request
     */
    private function requests(): array
    {
        return array_map(static fn(array $request): array => [$request[0], $request[2]], $this->client->requests);
    }

    #[Test]
    public function nothingDueSendsNothing(): void
    {
        $this->published(3);
        $this->scheduledRun();
        $this->at(self::LATER);

        $report = $this->scheduledRun();

        self::assertSame([], $this->client->requests);
        self::assertSame(0, $this->client->batches);
        self::assertFalse($report->hasFailures());
    }

    #[Test]
    public function selectorFindsWaitingPagesAndPagesAtOrBelowTimedPages(): void
    {
        $this->waiting(300, self::STARTS_AT);
        $this->published(303);
        $this->published(304);
        $this->published(302);
        $this->published(3);
        $this->updatePage(303, ['endtime' => self::STARTS_AT]);
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->insert('tt_content', [
            'uid' => 900, 'pid' => 3, 'CType' => 'text', 'header' => 'Early bird', 'endtime' => self::STARTS_AT,
        ]);

        $work = $this->get(DueSelector::class)->select($this->site(), 'preview', self::FIRST_RUN, self::LATER);
        $uids = static fn(array $publications): array => array_map(static fn($publication): int => $publication->source->uid, $publications);

        self::assertSame([300], $uids($work->waiting));
        self::assertSame([303, 304], $uids($work->byPageTimes));
        self::assertSame([3], $uids($work->byContentTimes));
        self::assertTrue($this->get(DueSelector::class)->select($this->site(), 'preview', self::LATER, self::LATER + 60)->byPageTimes === []);
    }

    private ?PageMapper $mapper = null;

    #[Test]
    public function waitingPageIsMappedForTheTarget(): void
    {
        $this->waiting(300, self::STARTS_AT);
        $this->scheduledRun();
        $this->at(self::LATER);
        $this->mapper = new RecordingPageMapper($this->get(PageMapper::class));

        $this->scheduledRun();

        self::assertSame([[300, 'preview']], $this->mapper->mapped);
    }

    #[Test]
    public function waitingPageIsPublishedAtItsStartTime(): void
    {
        $this->waiting(300, self::STARTS_AT);
        $this->scheduledRun();
        self::assertSame([], $this->client->requests, 'not yet due');
        $this->at(self::LATER);

        $report = $this->scheduledRun();

        self::assertSame([['batch:publishPage', $this->id(300)]], $this->requests());
        self::assertSame(1, $report->published);
        self::assertTrue($this->record(300)?->isPublished());
        self::assertFalse($this->record(300)->isWaiting());
    }

    #[Test]
    public function pagePublishedByTheRunRecordsItsFiles(): void
    {
        $this->waiting(300, self::STARTS_AT);
        $this->scheduledRun();
        $this->at(self::LATER);
        $this->mapper = new RecordingPageMapper($this->get(PageMapper::class));
        $this->mapper->files = new FileUsage([5]);

        $this->scheduledRun();

        self::assertSame([5], $this->get(PublicationRepository::class)->usageOf(new RecordReference('pages', 300), 'preview')->files);
    }

    #[Test]
    public function waitingPageHiddenInTheMeantimeNoLongerWaits(): void
    {
        $this->waiting(300, self::STARTS_AT);
        $this->updatePage(300, ['hidden' => 1]);
        $this->at(self::LATER);

        $report = $this->scheduledRun();

        self::assertSame([], $this->client->requests);
        self::assertCount(1, $report->failures);
        self::assertStringContainsString('Hidden pages are not published', $report->failures[0][1]);
        $record = $this->record(300);
        self::assertNotNull($record);
        self::assertFalse($record->isWaiting());
        self::assertTrue($record->hasFailure());
    }

    #[Test]
    public function pagesThatEndedAreRemovedDeepestFirst(): void
    {
        $this->updatePage(303, ['endtime' => self::STARTS_AT]);
        $this->published(303);
        $this->published(304);
        $this->scheduledRun();
        $this->at(self::LATER);

        $report = $this->scheduledRun();

        self::assertSame([['batch:removePage', $this->id(304)], ['batch:removePage', $this->id(303)]], $this->requests());
        self::assertSame(2, $report->removed);
        self::assertNull($this->record(303));
        self::assertNull($this->record(304));

        $this->client->requests = [];
        $this->scheduledRun();
        self::assertSame([], $this->client->requests, 'a second run acts only once');
    }

    #[Test]
    public function pageIsRepublishedWhenAContentElementEnds(): void
    {
        $this->published(3, 'before the element ended');
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->insert('tt_content', [
            'uid' => 900, 'pid' => 3, 'CType' => 'text', 'header' => 'Early bird', 'endtime' => self::STARTS_AT,
        ]);
        $this->scheduledRun();
        $this->at(self::LATER);

        $report = $this->scheduledRun();

        self::assertSame([['batch:publishPage', $this->id(3)]], $this->requests());
        self::assertSame(1, $report->republished);
    }

    #[Test]
    public function unchangedPageIsNotRepublished(): void
    {
        $this->at(self::LATER);
        $current = (new CanonicalJson())->checksum($this->get(PageMapper::class)->map(3)->document);
        $this->published(3, $current);
        $this->at(self::FIRST_RUN);
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->insert('tt_content', [
            'uid' => 900, 'pid' => 3, 'CType' => 'text', 'header' => 'Early bird', 'endtime' => self::STARTS_AT,
        ]);
        $this->scheduledRun();
        $this->at(self::LATER);

        $this->scheduledRun();

        self::assertSame([], $this->client->requests);
    }

    #[Test]
    public function entriesAreCutIntoBatches(): void
    {
        $configuration = $this->createStub(ExtensionConfiguration::class);
        $configuration->method('get')->willReturn('2');
        $this->updatePage(303, ['endtime' => self::STARTS_AT]);
        $this->updatePage(302, ['endtime' => self::STARTS_AT]);
        $this->published(302);
        $this->published(303);
        $this->published(304);
        $this->scheduledRun();
        $this->at(self::LATER);

        $report = $this->scheduledRun($configuration);

        self::assertSame(2, $this->client->batches);
        self::assertSame(3, $report->removed);
        self::assertSame(['batch:removePage', $this->id(304)], $this->requests()[0]);
    }

    #[Test]
    public function rejectedEntryIsRecordedAndOthersProceed(): void
    {
        $this->waiting(300, self::STARTS_AT);
        $this->updatePage(303, ['endtime' => self::STARTS_AT]);
        $this->published(303);
        $this->scheduledRun();
        $this->at(self::LATER);
        $this->client->willAnswer(Outcome::rejected(400, 'Invalid page'));

        $report = $this->scheduledRun();

        self::assertSame([['batch:publishPage', $this->id(300)], ['batch:removePage', $this->id(303)]], $this->requests());
        self::assertSame('rejected: Invalid page', $report->failures[0][1]);
        self::assertTrue($this->record(300)?->hasFailure());
        self::assertFalse($this->record(300)->isWaiting(), 'rejected: the editor has to act');
        self::assertNull($this->record(303));
    }

    #[Test]
    public function unreachableTargetIsTriedAgainByTheNextRun(): void
    {
        $this->waiting(300, self::STARTS_AT);
        $this->updatePage(303, ['endtime' => self::STARTS_AT]);
        $this->published(303);
        $this->scheduledRun();
        $this->at(self::LATER);
        $this->client->batchFailures = [Outcome::failed(null, 'Target "preview" could not be reached')];

        $report = $this->scheduledRun();

        self::assertTrue($report->requestFailed);
        self::assertTrue($report->hasFailures());
        self::assertTrue($this->record(300)?->isWaiting());
        self::assertTrue($this->record(303)?->hasFailure());

        $this->client->requests = [];
        $this->at(self::LATER + 300);
        $second = $this->scheduledRun();

        self::assertSame([['batch:publishPage', $this->id(300)], ['batch:removePage', $this->id(303)]], $this->requests());
        self::assertFalse($second->hasFailures());
        self::assertNull($this->record(303));
    }

    #[Test]
    public function runIsSkippedWhileAnotherHoldsTheLock(): void
    {
        $this->waiting(300, self::STARTS_AT);
        $this->at(self::LATER);
        $capabilities = LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK;
        $other = $this->get(LockFactory::class)->createLocker('fortlet_publisher_' . sha1('scheduled:main:preview'), $capabilities);
        self::assertTrue($other->acquire($capabilities));

        try {
            $report = $this->scheduledRun();
        } finally {
            $other->release();
        }

        self::assertTrue($report->skipped);
        self::assertSame([], $this->client->requests);
        self::assertTrue($this->record(300)?->isWaiting());
    }

    #[Test]
    public function queuedJobIsSentAfterTheReachedTimes(): void
    {
        $this->updatePage(303, ['endtime' => self::STARTS_AT]);
        $this->published(303);
        $this->scheduledRun();
        $this->at(self::LATER);
        $this->get(QueueRepository::class)->enqueue('main', 'preview', 2, 1, QueueAction::Publish, 1, [2 => 0, 3 => 1], new \DateTimeImmutable('@' . self::LATER));

        $report = $this->scheduledRun();

        self::assertSame(
            [['batch:removePage', $this->id(303)], ['batch:publishPage', $this->id(2)], ['batch:publishPage', $this->id(3)]],
            $this->requests(),
        );
        self::assertSame([1, 2, 0], [$report->removed, $report->queueSent, $report->queueFailed]);

        $this->client->requests = [];
        $this->scheduledRun();
        self::assertSame([], $this->client->requests, 'a second run sends nothing');
    }
}
