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
}
