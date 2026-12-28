<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Queue;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Controller\QueueController;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\FileDigests;
use Dwenzel\FortletPublisher\Mapping\ItemMapper;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Publication\ReferencedItems;
use Dwenzel\FortletPublisher\Publication\UnusedItems;
use Dwenzel\FortletPublisher\Queue\EntryState;
use Dwenzel\FortletPublisher\Queue\JobList;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use Dwenzel\FortletPublisher\Queue\QueueSender;
use Dwenzel\FortletPublisher\Scheduling\RunReport;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Jobs of the records the publishing module lists: counted and enqueued through the queue
 * route, and sent by the queue sender with the single-record mapping, in batches.
 */
final class QueueRecordsTest extends FunctionalTestCase
{
    private const NAMESPACE = '8f2d4b6a-1c3e-4a5b-9d7f-0e1a2b3c4d5e';
    private const ADMIN = 1;
    private const CONTACTS = 'tx_fortlettest_contact';

    protected array $testExtensionsToLoad = [
        'dwenzel/fortlet-publisher',
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Extensions/fortlet_test',
    ];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    private FakeTargetClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/listing.csv');
        $this->client = new FakeTargetClient();
        // as the backend and the command line set it
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
    }

    private function target(): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('listing')->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    /**
     * @param array<string, int|string> $body
     * @return array{int, array<string, mixed>}
     */
    private function request(array $body): array
    {
        $user = $this->setUpBackendUser(self::ADMIN);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        $response = $this->get(QueueController::class)->handle(
            (new ServerRequest('https://www.example.org/typo3/ajax/fortlet-publisher/queue', 'POST'))->withParsedBody($body),
        );
        $json = json_decode((string)$response->getBody(), true);
        self::assertIsArray($json);

        /** @var array<string, mixed> $json */
        return [$response->getStatusCode(), $json];
    }

    /**
     * @param positive-int $batchSize
     */
    private function send(int $batchSize = 50): RunReport
    {
        $sender = new QueueSender(
            $this->get(QueueRepository::class),
            $this->get(PageMapper::class),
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

    private function id(int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, self::CONTACTS, $uid);
    }

    #[Test]
    public function theDialogCountsTheListedRecordsAndThoseLeftOut(): void
    {
        [$status, $json] = $this->request(['action' => 'countRecords', 'page' => 679, 'target' => 'preview', 'states' => 'notPublished']);

        self::assertSame(200, $status);
        self::assertIsArray($json['labels']);
        self::assertSame('Publish the records of "People" to Preview', $json['labels']['title']);
        self::assertSame('120 listed record(s)', $json['labels']['depth']);
        self::assertIsArray($json['depths']);
        $listed = $json['depths'][0];
        self::assertIsArray($listed);
        self::assertSame(119, $listed['pages']);
        self::assertSame([['label' => 'hidden', 'count' => 1]], $listed['leftOut']);
        self::assertSame([], $this->get(QueueRepository::class)->jobs(null, new \DateTimeImmutable('@0')), 'counting queues nothing');
    }

    #[Test]
    public function confirmingEnqueuesOneJobOfTheRecordsThatCanBePublished(): void
    {
        [$status, $json] = $this->request(['action' => 'enqueueRecords', 'page' => 679, 'target' => 'preview', 'states' => 'notPublished']);

        self::assertSame(200, $status, json_encode($json) ?: '');
        $jobs = $this->get(QueueRepository::class)->jobs(null, new \DateTimeImmutable('@0'));
        self::assertCount(1, $jobs);
        self::assertTrue($jobs[0]->records);
        self::assertSame(119, $jobs[0]->total);
        $entries = $this->get(QueueRepository::class)->queued('listing', 'preview');
        self::assertCount(119, $entries);
        self::assertSame(self::CONTACTS, $entries[0]->sourceTable);
        self::assertNotContains(1119, array_map(static fn($entry): int => $entry->sourceUid, $entries), 'the hidden record is left out');

        $user = $this->setUpBackendUser(self::ADMIN);
        $list = $this->get(JobList::class)->forUser($user, $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user));
        self::assertSame('Publish 119 records of "People" to Preview', $list[0]['title']);
        self::assertSame('chosen records', $list[0]['depth']);
    }

    #[Test]
    public function recordsOfEntriesThatFollowTheirPagesAreNotEnqueued(): void
    {
        $this->request(['action' => 'enqueueRecords', 'page' => 679, 'target' => 'preview']);

        $tables = array_unique(array_map(static fn($entry): string => $entry->sourceTable, $this->get(QueueRepository::class)->queued('listing', 'preview')));
        self::assertSame([self::CONTACTS], array_values($tables));
    }

    #[Test]
    public function nothingToPublishIsRefused(): void
    {
        [$status] = $this->request(['action' => 'enqueueRecords', 'page' => 679, 'target' => 'preview', 'states' => 'edited']);

        self::assertSame(400, $status);
    }

    #[Test]
    public function theSenderPublishesTheRecordsInBatches(): void
    {
        $this->get(QueueRepository::class)->enqueueRecords('listing', 'preview', 671, QueueAction::Publish, 1, [
            new RecordReference(self::CONTACTS, 31),
            new RecordReference(self::CONTACTS, 32),
            new RecordReference(self::CONTACTS, 33),
        ], new \DateTimeImmutable('-10 minutes'));

        $report = $this->send(2);

        self::assertSame(2, $this->client->batches);
        self::assertSame(
            [['batch:publishItem', $this->id(31)], ['batch:publishItem', $this->id(32)], ['batch:publishItem', $this->id(33)]],
            array_map(static fn(array $request): array => [$request[0], $request[2]], $this->client->requests),
        );
        self::assertSame(3, $report->queueSent);
        self::assertTrue($this->get(PublicationRepository::class)->find(new RecordReference(self::CONTACTS, 32), 'preview')?->isPublished());
        self::assertSame([], $this->get(QueueRepository::class)->queued('listing', 'preview'));
    }

    #[Test]
    public function aRecordThatCannotBePublishedFailsWithItsReason(): void
    {
        $job = $this->get(QueueRepository::class)->enqueueRecords('listing', 'preview', 679, QueueAction::Publish, 1, [new RecordReference(self::CONTACTS, 1119)], new \DateTimeImmutable('-10 minutes'));

        $report = $this->send();

        self::assertSame([], $this->client->requests);
        self::assertSame(1, $report->queueFailed);
        self::assertSame(1, $this->get(QueueRepository::class)->find($job)?->count(EntryState::Failed));
        self::assertStringContainsString('hidden', $this->get(QueueRepository::class)->failures($job)[0]->reason);
    }

    #[Test]
    public function aNewJobCancelsTheQueuedEntriesOfTheSameRecords(): void
    {
        $queue = $this->get(QueueRepository::class);
        $first = $queue->enqueueRecords('listing', 'preview', 671, QueueAction::Publish, 1, [new RecordReference(self::CONTACTS, 31)], new \DateTimeImmutable('-10 minutes'));
        $queue->enqueueRecords('listing', 'preview', 671, QueueAction::Publish, 1, [new RecordReference(self::CONTACTS, 31)], new \DateTimeImmutable('-5 minutes'));

        self::assertSame(1, $queue->find($first)?->count(EntryState::Cancelled));
        self::assertCount(1, $queue->queued('listing', 'preview'));
        self::assertSame([31 => ['preview' => QueueAction::Publish]], $queue->pendingForRecords(self::CONTACTS, [31, 32]));
    }
}
