<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Queue;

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
use Dwenzel\FortletPublisher\Queue\EntryState;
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
 * Jobs remove the items of `withPages` records that their pages no longer use.
 */
final class QueueUnusedItemsTest extends FunctionalTestCase
{
    private const NAMESPACE = '5e0c7a1d-3b94-4f2e-9d61-8a2f4c6b1e37';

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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/follow.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/items.csv');
        $this->client = new FakeTargetClient();
    }

    private function target(string $site = 'follow'): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier($site)->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    private function send(string $site = 'follow'): RunReport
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
        $report = new RunReport($this->target($site));
        $sender->send($this->target($site), $report, 50);

        return $report;
    }

    /**
     * @param array<int, int> $pages page uid => level
     */
    private function enqueue(QueueAction $action, array $pages, string $site = 'follow'): int
    {
        return $this->get(QueueRepository::class)->enqueue($site, 'preview', (int)array_key_first($pages), 0, $action, 1, $pages, new \DateTimeImmutable('-10 minutes'));
    }

    private function id(string $table, int $uid, string $namespace = self::NAMESPACE): string
    {
        return $this->get(FortletIdGenerator::class)->forUid($namespace, $table, $uid);
    }

    /**
     * @return list<array{string, string}>
     */
    private function requests(): array
    {
        return array_map(static fn(array $request): array => [$request[0], $request[2]], $this->client->requests);
    }

    private function publishAll(): void
    {
        $this->enqueue(QueueAction::Publish, [651 => 0, 652 => 0, 653 => 1]);
        $this->send();
        $this->client->requests = [];
    }

    private function isPublished(int $contact): bool
    {
        return (bool)$this->get(PublicationRepository::class)->find(new RecordReference('tx_fortlettest_contact', $contact), 'preview')?->isPublished();
    }

    #[Test]
    public function removingTheLastPageRemovesItsItemAfterIt(): void
    {
        $this->publishAll();
        self::assertTrue($this->isPublished(23));

        $job = $this->enqueue(QueueAction::Remove, [653 => 0]);
        $report = $this->send();

        self::assertSame([
            ['batch:removePage', $this->id('pages', 653)],
            ['batch:removeItem', $this->id('tx_fortlettest_contact', 23)],
        ], $this->requests());
        self::assertFalse($this->isPublished(23));
        self::assertTrue($this->isPublished(21));
        self::assertSame(2, $report->queueSent);
        $finished = $this->get(QueueRepository::class)->find($job);
        self::assertNotNull($finished);
        self::assertSame(2, $finished->total);
        self::assertSame(2, $finished->count(EntryState::Sent));
        self::assertNotNull($finished->finishedAt);
    }

    #[Test]
    public function anItemAnotherPageStillUsesStays(): void
    {
        $this->publishAll();
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['tx_test_contacts' => '21'], ['uid' => 6510]);

        $this->enqueue(QueueAction::Publish, [651 => 0]);
        $this->send();

        // Ada is used by "Contact", Grace by no page any more
        self::assertSame([
            ['batch:publishPage', $this->id('pages', 651)],
            ['batch:removeItem', $this->id('tx_fortlettest_contact', 22)],
        ], $this->requests());
        self::assertTrue($this->isPublished(21));
        self::assertFalse($this->isPublished(22));
    }

    #[Test]
    public function anItemReferredToAgainLaterInTheSameJobStays(): void
    {
        $this->publishAll();
        $connection = $this->getConnectionPool()->getConnectionForTable('tt_content');
        $connection->update('tt_content', ['tx_test_contacts' => '21'], ['uid' => 6510]);
        $connection->update('tt_content', ['tx_test_contacts' => '21,22'], ['uid' => 6520]);

        $this->enqueue(QueueAction::Publish, [651 => 0, 652 => 1]);
        $this->send();

        self::assertSame([
            ['batch:publishPage', $this->id('pages', 651)],
            ['batch:publishPage', $this->id('pages', 652)],
        ], $this->requests());
        self::assertTrue($this->isPublished(22));
    }

    #[Test]
    public function removingABranchRemovesTheItemsOnlyItUsed(): void
    {
        $this->publishAll();
        $this->enqueue(QueueAction::Remove, [651 => 0, 653 => 1]);

        $this->send();

        self::assertSame([
            ['batch:removePage', $this->id('pages', 653)],
            ['batch:removePage', $this->id('pages', 651)],
            ['batch:removeItem', $this->id('tx_fortlettest_contact', 22)],
            ['batch:removeItem', $this->id('tx_fortlettest_contact', 23)],
        ], $this->requests());
        self::assertTrue($this->isPublished(21));
    }

    #[Test]
    public function nothingIsRemovedWhileReferencesAreNotRecorded(): void
    {
        $this->publishAll();
        // "Contact" was published before the references were recorded
        $this->getConnectionPool()->getConnectionForTable(PublicationRepository::TABLE)
            ->update(PublicationRepository::TABLE, ['items_recorded' => 0], ['source_table' => 'pages', 'source_uid' => 652]);

        $this->enqueue(QueueAction::Remove, [653 => 0]);
        $this->send();

        self::assertSame([['batch:removePage', $this->id('pages', 653)]], $this->requests());
        self::assertTrue($this->isPublished(23));
    }

    #[Test]
    public function itemsOfOwnRecordsStay(): void
    {
        $this->enqueue(QueueAction::Publish, [601 => 0, 602 => 0], 'items');
        $this->send('items');
        $this->client->requests = [];

        $this->enqueue(QueueAction::Remove, [601 => 0, 602 => 0], 'items');
        $this->send('items');

        self::assertSame(['batch:removePage', 'batch:removePage'], array_column($this->requests(), 0));
        self::assertTrue((bool)$this->get(PublicationRepository::class)->find(new RecordReference('tx_fortlettest_contact', 11), 'preview')?->isPublished());
    }
}
