<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Publication;

use Dwenzel\FortletPublisher\Client\BatchResult;
use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\OutcomeKind;
use Dwenzel\FortletPublisher\Client\TargetClient;
use Dwenzel\FortletPublisher\Client\TypeList;
use Dwenzel\FortletPublisher\Client\Violation;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\FileDigests;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\PublicationState;
use Dwenzel\FortletPublisher\Publication\PublicationStatusService;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Publication\SourcedEntry;
use Dwenzel\FortletPublisher\Client\BatchEntry;
use Dwenzel\FortletPublisher\Mapping\FileUsage;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PublisherTest extends FunctionalTestCase
{
    private const PAGE_ID = '86f7183b-4975-5ded-a6a6-b48ea842aa2a';
    private const ITEM_ID = '306f7506-91f6-5db7-a10a-486b4fd31f87';

    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    /** @var list<Outcome> */
    private array $outcomes = [];

    private Target $preview;
    private Target $production;
    private RecordReference $page;
    private Context $context;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preview = new Target('main', 'preview', 'Preview', 'https://preview.example.org', 'key-preview');
        $this->production = new Target('main', 'production', 'Production', 'https://fortlet.example.org', 'key-production');
        $this->page = new RecordReference('pages', 42);
        $this->context = $this->get(Context::class);
        $this->setTime('2026-12-20 12:00:00');
    }

    private function setTime(string $time): void
    {
        $this->context->setAspect('date', new DateTimeAspect(new \DateTimeImmutable($time)));
    }

    private function publisher(): Publisher
    {
        $test = $this;
        $client = new class ($test) implements TargetClient {
            public function __construct(private readonly PublisherTest $test) {}

            public function publishPage(Target $target, string $id, array|\stdClass|\JsonSerializable $page): Outcome
            {
                return $this->test->nextOutcome();
            }

            public function publishItem(Target $target, string $id, array|\stdClass|\JsonSerializable $item): Outcome
            {
                return $this->test->nextOutcome();
            }

            public function removePage(Target $target, string $id): Outcome
            {
                return $this->test->nextOutcome();
            }

            public function removeItem(Target $target, string $id): Outcome
            {
                return $this->test->nextOutcome();
            }

            public function publishShared(Target $target, string $name, ?string $locale, array $document): Outcome
            {
                return $this->test->nextOutcome();
            }

            public function missingFiles(Target $target, array $digests): array
            {
                return [];
            }

            public function uploadFile(Target $target, string $digest, string $mediaType, string $path): Outcome
            {
                return Outcome::success(200);
            }

            public function types(Target $target): TypeList
            {
                return new TypeList([]);
            }

            public function batch(Target $target, array $entries): BatchResult
            {
                return new BatchResult(array_map(fn(): Outcome => $this->test->nextOutcome(), $entries));
            }
        };

        return new Publisher($client, $this->get(PublicationRepository::class), new CanonicalJson(), $this->context, new FileUploader($client, $this->get(FileDigests::class)));
    }

    public function nextOutcome(): Outcome
    {
        return array_shift($this->outcomes) ?? Outcome::success(200);
    }

    private function repository(): PublicationRepository
    {
        return $this->get(PublicationRepository::class);
    }

    #[Test]
    public function firstPublicationIsRecordedWithTimeAndChecksum(): void
    {
        $data = ['id' => self::PAGE_ID, 'data' => ['title' => 'About']];

        $this->publisher()->publishPage($this->preview, $this->page, self::PAGE_ID, $data);

        $publication = $this->repository()->find($this->page, 'preview');
        self::assertNotNull($publication);
        self::assertSame(self::PAGE_ID, $publication->fortletId);
        self::assertSame(PublicationKind::Page, $publication->kind);
        self::assertSame('main', $publication->site);
        self::assertEquals(new \DateTimeImmutable('2026-12-20 12:00:00'), $publication->publishedAt);
        self::assertSame((new CanonicalJson())->checksum($data), $publication->checksum);
        self::assertFalse($publication->hasFailure());
    }

    #[Test]
    public function republicationReplacesTheEntry(): void
    {
        $publisher = $this->publisher();
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'A']);
        $this->setTime('2026-12-20 14:00:00');
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'B']);

        $publication = $this->repository()->find($this->page, 'preview');
        self::assertNotNull($publication);
        self::assertSame((new CanonicalJson())->checksum(['title' => 'B']), $publication->checksum);
        self::assertEquals(new \DateTimeImmutable('2026-12-20 14:00:00'), $publication->publishedAt);
        self::assertSame(1, $this->get(ConnectionPool::class)->getConnectionForTable(PublicationRepository::TABLE)->count('uid', PublicationRepository::TABLE, []));
    }

    #[Test]
    public function targetsAreIndependent(): void
    {
        $publisher = $this->publisher();
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'A']);

        self::assertNotNull($this->repository()->find($this->page, 'preview'));
        self::assertNull($this->repository()->find($this->page, 'production'));

        $publisher->publishPage($this->production, $this->page, self::PAGE_ID, ['title' => 'B']);

        $json = new CanonicalJson();
        self::assertSame($json->checksum(['title' => 'A']), $this->repository()->find($this->page, 'preview')?->checksum);
        self::assertSame($json->checksum(['title' => 'B']), $this->repository()->find($this->page, 'production')?->checksum);
    }

    #[Test]
    public function failureAfterSuccessKeepsTimeAndChecksum(): void
    {
        $publisher = $this->publisher();
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'A']);
        $this->setTime('2026-12-20 15:00:00');
        $this->outcomes = [Outcome::rejected(400, 'Invalid page', [new Violation('/data/title', 'is required')])];
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => '']);

        $publication = $this->repository()->find($this->page, 'preview');
        self::assertNotNull($publication);
        self::assertEquals(new \DateTimeImmutable('2026-12-20 12:00:00'), $publication->publishedAt);
        self::assertSame((new CanonicalJson())->checksum(['title' => 'A']), $publication->checksum);
        self::assertEquals(new \DateTimeImmutable('2026-12-20 15:00:00'), $publication->failedAt);
        self::assertSame(OutcomeKind::Rejected, $publication->failureKind);
        self::assertSame('Invalid page', $publication->failureMessage);
        self::assertEquals([new Violation('/data/title', 'is required')], $publication->failureViolations);
    }

    #[Test]
    public function successClearsTheFailure(): void
    {
        $publisher = $this->publisher();
        $this->outcomes = [Outcome::rejected(400, 'Invalid page', [new Violation('/parent', 'parent page is not stored')])];
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'A']);
        self::assertCount(1, $this->repository()->find($this->page, 'preview')->failureViolations ?? []);
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'A']);

        $publication = $this->repository()->find($this->page, 'preview');
        self::assertNotNull($publication);
        self::assertFalse($publication->hasFailure());
        self::assertSame('', $publication->failureMessage);
        self::assertSame([], $publication->failureViolations);
    }

    #[Test]
    public function atMostTwentyViolationsAreKeptWithShortenedMessages(): void
    {
        $violations = array_map(
            static fn(int $index): Violation => new Violation('/data/items/' . $index, str_repeat('x', 600)),
            range(1, 25),
        );
        $this->outcomes = [Outcome::rejected(400, 'Invalid page', $violations)];
        $this->publisher()->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'A']);

        $kept = $this->repository()->find($this->page, 'preview')->failureViolations ?? [];
        self::assertCount(20, $kept);
        self::assertSame('/data/items/20', $kept[19]->location);
        self::assertSame(500, mb_strlen($kept[0]->message));
    }

    #[Test]
    public function firstAttemptThatFailsIsRecordedAsNotPublished(): void
    {
        $this->outcomes = [Outcome::notAuthorised(401, 'Unauthorized')];

        $this->publisher()->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'A']);

        $status = $this->get(PublicationStatusService::class)->statusOf($this->page, 'preview');
        self::assertSame(PublicationState::NotPublished, $status->state);
        self::assertSame(OutcomeKind::NotAuthorised, $status->failureKind);
    }

    #[Test]
    public function removalClearsTheRecord(): void
    {
        $publisher = $this->publisher();
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'A']);
        $publisher->removePage($this->preview, $this->page, self::PAGE_ID);

        self::assertNull($this->repository()->find($this->page, 'preview'));
        self::assertSame(PublicationState::NotPublished, $this->get(PublicationStatusService::class)->statusOf($this->page, 'preview')->state);
    }

    #[Test]
    public function failedRemovalIsRecordedAndKeepsThePublication(): void
    {
        $publisher = $this->publisher();
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'A']);
        $this->outcomes = [Outcome::rejected(400, 'Cannot delete a page that has child pages')];
        $publisher->removePage($this->preview, $this->page, self::PAGE_ID);

        $publication = $this->repository()->find($this->page, 'preview');
        self::assertNotNull($publication);
        self::assertTrue($publication->isPublished());
        self::assertSame('Cannot delete a page that has child pages', $publication->failureMessage);
    }

    #[Test]
    public function statusReflectsChangedData(): void
    {
        $this->publisher()->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'A']);
        $service = $this->get(PublicationStatusService::class);
        $json = new CanonicalJson();

        self::assertSame(PublicationState::Published, $service->statusOf($this->page, 'preview', $json->checksum(['title' => 'A']))->state);
        self::assertSame(PublicationState::Changed, $service->statusOf($this->page, 'preview', $json->checksum(['title' => 'B']))->state);
    }

    #[Test]
    public function recordOfADeletedSourceRecordStays(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->publisher()->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'A']);
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['deleted' => 1], ['uid' => 42]);

        $listed = $this->repository()->findByTarget('main', 'preview');
        self::assertCount(1, $listed);
        self::assertSame(42, $listed[0]->source->uid);
    }

    #[Test]
    public function publishedRecordIsFoundByItsFortletId(): void
    {
        $item = new RecordReference('tx_example_record', 7);
        $this->publisher()->publishItem($this->preview, $item, self::ITEM_ID, ['id' => self::ITEM_ID]);

        $found = $this->repository()->findByFortletId(self::ITEM_ID, 'preview');
        self::assertNotNull($found);
        self::assertSame('tx_example_record', $found->source->table);
        self::assertSame(7, $found->source->uid);
        self::assertSame(PublicationKind::Item, $found->kind);
        self::assertNull($this->repository()->findByFortletId(self::ITEM_ID, 'production'));
        self::assertNull($this->repository()->findByFortletId(self::PAGE_ID, 'preview'));
    }

    /**
     * @return list<string> the items the page's publication on the target refers to, as "table:uid"
     * @phpstan-impure
     */
    private function referencedItems(string $target): array
    {
        $publication = $this->repository()->find($this->page, $target);
        if ($publication === null) {
            return [];
        }
        $items = array_map(
            static fn(RecordReference $item): string => $item->table . ':' . $item->uid,
            $this->repository()->itemsReferencedBy($target, [$publication->uid]),
        );
        sort($items);

        return $items;
    }

    #[Test]
    public function itemsOfAPageAreRecordedAndReplaced(): void
    {
        $ada = new RecordReference('tx_people', 1);
        $grace = new RecordReference('tx_people', 2);
        $publisher = $this->publisher();

        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'Team'], new FileUsage(), [$ada, $grace, $ada]);
        self::assertSame(['tx_people:1', 'tx_people:2'], $this->referencedItems('preview'));
        self::assertSame([], $this->referencedItems('production'));

        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'Team 2'], new FileUsage(), [$ada]);
        self::assertSame(['tx_people:1'], $this->referencedItems('preview'));
    }

    #[Test]
    public function itemsStayWhenThePageIsUnchangedOrFails(): void
    {
        $ada = new RecordReference('tx_people', 1);
        $publisher = $this->publisher();
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'Team'], new FileUsage(), [$ada]);

        $publisher->confirmPage($this->preview, $this->page, new FileUsage(), [$ada]);
        self::assertSame(['tx_people:1'], $this->referencedItems('preview'));

        $this->outcomes = [Outcome::rejected(400, 'Invalid page')];
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => ''], new FileUsage(), []);
        self::assertSame(['tx_people:1'], $this->referencedItems('preview'));
    }

    #[Test]
    public function itemsOfARemovedPageAreForgotten(): void
    {
        $publisher = $this->publisher();
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'Team'], new FileUsage(), [new RecordReference('tx_people', 1)]);

        $publisher->removePage($this->preview, $this->page, self::PAGE_ID);

        self::assertSame(0, $this->get(ConnectionPool::class)->getConnectionForTable(PublicationRepository::ITEM_USAGE_TABLE)->count('uid', PublicationRepository::ITEM_USAGE_TABLE, []));
    }

    #[Test]
    public function itemsOfPagesInABatchAreRecorded(): void
    {
        $this->publisher()->batch($this->preview, [
            new SourcedEntry(new RecordReference('tx_people', 1), BatchEntry::publishItem(self::ITEM_ID, ['name' => 'Ada'])),
            new SourcedEntry($this->page, BatchEntry::publishPage(self::PAGE_ID, ['title' => 'Team']), new FileUsage(), [new RecordReference('tx_people', 1)]),
        ]);

        self::assertSame(['tx_people:1'], $this->referencedItems('preview'));
    }

    #[Test]
    public function itemsAreRecordedForATargetOnceEveryPublishedPageHasThem(): void
    {
        $publisher = $this->publisher();
        self::assertTrue($this->repository()->itemsRecorded('main', 'preview'));

        // published before the items were recorded
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'Team']);
        $publisher->publishPage($this->preview, new RecordReference('pages', 43), self::ITEM_ID, ['title' => 'Contact'], new FileUsage(), []);
        self::assertFalse($this->repository()->itemsRecorded('main', 'preview'));
        self::assertTrue($this->repository()->itemsRecorded('main', 'production'));

        self::assertTrue($this->repository()->recordItems($this->page, 'preview', [new RecordReference('tx_people', 1)]));
        self::assertTrue($this->repository()->itemsRecorded('main', 'preview'));
        self::assertSame(['tx_people:1'], $this->referencedItems('preview'));
        self::assertFalse($this->repository()->recordItems(new RecordReference('pages', 99), 'preview', []));
    }

    #[Test]
    public function unusedItemsAreThoseNoRecordedPageRefersTo(): void
    {
        $ada = new RecordReference('tx_people', 1);
        $grace = new RecordReference('tx_people', 2);
        $summit = new RecordReference('tx_events', 1);
        $publisher = $this->publisher();
        $publisher->publishItem($this->preview, $ada, 'a0000000-0000-5000-8000-000000000001', ['name' => 'Ada']);
        $publisher->publishItem($this->preview, $grace, 'a0000000-0000-5000-8000-000000000002', ['name' => 'Grace']);
        $publisher->publishItem($this->preview, $summit, 'a0000000-0000-5000-8000-000000000003', ['name' => 'Summit']);
        $publisher->publishItem($this->production, $ada, 'a0000000-0000-5000-8000-000000000001', ['name' => 'Ada']);
        $publisher->publishPage($this->preview, $this->page, self::PAGE_ID, ['title' => 'Team'], new FileUsage(), [$ada]);

        $names = static fn(array $publications): array => array_map(static fn($publication): string => $publication->source->table . ':' . $publication->source->uid, $publications);
        self::assertSame(['tx_people:2'], $names($this->repository()->findUnusedItems('main', 'preview', ['tx_people'])));
        self::assertSame(['tx_people:2', 'tx_events:1'], $names($this->repository()->findUnusedItems('main', 'preview', ['tx_people', 'tx_events'])));
        self::assertSame([], $names($this->repository()->findUnusedItems('main', 'preview', ['tx_people'], [$ada])));
        self::assertSame(['tx_people:2'], $names($this->repository()->findUnusedItems('main', 'preview', ['tx_people'], [$ada, $grace])));
        self::assertSame(['tx_people:1'], $names($this->repository()->findUnusedItems('main', 'production', ['tx_people'])));
        self::assertSame([], $this->repository()->findUnusedItems('main', 'preview', []));
    }
}
