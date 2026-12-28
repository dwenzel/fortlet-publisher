<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Queue;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\FileDigests;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\ItemMapper;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Publication\ReferencedItems;
use Dwenzel\FortletPublisher\Publication\UnusedItems;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use Dwenzel\FortletPublisher\Queue\QueueSender;
use Dwenzel\FortletPublisher\Scheduling\RunReport;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Queued pages that refer to independent items.
 */
final class QueueItemsTest extends FunctionalTestCase
{
    private const NAMESPACE = '2b7e4c91-5d3a-4f08-8c6e-1a9f3d7b5e24';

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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/items.csv');
        $this->client = new FakeTargetClient();
    }

    private function target(): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('items')->get('preview');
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

    /**
     * @param array<int, int> $pages page uid => level
     */
    private function enqueue(array $pages): int
    {
        return $this->get(QueueRepository::class)->enqueue('items', 'preview', (int)array_key_first($pages), 0, QueueAction::Publish, 1, $pages, new \DateTimeImmutable('-10 minutes'));
    }

    private function id(string $table, int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, $table, $uid);
    }

    /**
     * @return list<array{string, string}>
     */
    private function requests(): array
    {
        return array_map(static fn(array $request): array => [$request[0], $request[2]], $this->client->requests);
    }

    private function publishBoth(): void
    {
        $this->enqueue([601 => 0, 602 => 0]);
        $this->send();
        $this->client->requests = [];
        $this->client->batches = 0;
    }

    #[Test]
    public function itemsAreSentOnceBeforeThePagesThatReferToThem(): void
    {
        $job = $this->enqueue([601 => 0, 602 => 0]);

        $report = $this->send();

        self::assertSame([
            ['batch:publishItem', $this->id('tx_fortlettest_contact', 12)],
            ['batch:publishItem', $this->id('tx_fortlettest_contact', 11)],
            ['batch:publishPage', $this->id('pages', 601)],
            ['batch:publishPage', $this->id('pages', 602)],
        ], $this->requests());
        self::assertSame(1, $this->client->batches);
        self::assertSame(2, $report->queueSent);
        self::assertSame(0, $report->queueFailed);
        self::assertNotNull($this->get(QueueRepository::class)->find($job)?->finishedAt);
        self::assertTrue((bool)$this->get(PublicationRepository::class)->find(new RecordReference('tx_fortlettest_contact', 11), 'preview')?->isPublished());
    }

    #[Test]
    public function anUnchangedPageWithAChangedItemSendsOnlyTheItem(): void
    {
        $this->publishBoth();
        $this->getConnectionPool()->getConnectionForTable('tx_fortlettest_contact')
            ->update('tx_fortlettest_contact', ['email' => 'ada@example.com'], ['uid' => 11]);
        $this->enqueue([602 => 0]);

        $report = $this->send();

        self::assertSame([['batch:publishItem', $this->id('tx_fortlettest_contact', 11)]], $this->requests());
        self::assertSame(1, $report->queueSent);
        self::assertSame(0, $report->queueFailed);
    }

    #[Test]
    public function unchangedPagesAreSentAgainWithAnItemTheTargetLost(): void
    {
        $this->publishBoth();
        $this->get(PublicationRepository::class)->recordRemoval(new RecordReference('tx_fortlettest_contact', 11), $this->target());
        $this->enqueue([601 => 0, 602 => 0]);

        $this->send();

        self::assertSame([
            ['batch:publishItem', $this->id('tx_fortlettest_contact', 11)],
            ['batch:publishPage', $this->id('pages', 601)],
            ['batch:publishPage', $this->id('pages', 602)],
        ], $this->requests());
    }

    #[Test]
    public function unchangedPagesWithUnchangedItemsSendNothing(): void
    {
        $this->publishBoth();
        $this->enqueue([601 => 0, 602 => 0]);

        $report = $this->send();

        self::assertSame([], $this->requests());
        self::assertSame(2, $report->queueSent);
    }

    #[Test]
    public function aPageIsNotSplitFromItsItems(): void
    {
        $this->enqueue([601 => 0, 602 => 0]);

        $this->send(2);

        self::assertSame(2, $this->client->batches, 'the first page with its two items exceeds the batch size and is sent alone');
        self::assertSame(['batch:publishPage', $this->id('pages', 601)], $this->requests()[2]);
        self::assertSame([['batch:publishPage', $this->id('pages', 602)]], array_slice($this->requests(), 3));
    }

    #[Test]
    public function aFailedItemIsReportedWithoutFailingItsPage(): void
    {
        $this->client->willAnswer(Outcome::rejected(400, 'email is invalid'));
        $this->enqueue([602 => 0]);

        $report = $this->send();

        self::assertSame(1, $report->queueSent);
        self::assertSame(0, $report->queueFailed);
        self::assertSame([['item ' . $this->id('tx_fortlettest_contact', 11), 'rejected: email is invalid']], $report->failures);
    }
}
