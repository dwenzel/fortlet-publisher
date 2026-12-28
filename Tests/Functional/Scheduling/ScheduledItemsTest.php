<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Scheduling;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\FileDigests;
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
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use Dwenzel\FortletPublisher\Queue\QueueSender;
use Dwenzel\FortletPublisher\Scheduling\DueSelector;
use Dwenzel\FortletPublisher\Scheduling\GoneItems;
use Dwenzel\FortletPublisher\Scheduling\RunReport;
use Dwenzel\FortletPublisher\Scheduling\ScheduledRun;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Scheduled runs that publish pages referring to independent items.
 */
final class ScheduledItemsTest extends FunctionalTestCase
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

    private function target(string $site = 'items'): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier($site)->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    private function id(string $table, int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, $table, $uid);
    }

    private function scheduledRun(string $site = 'items'): RunReport
    {
        $publisher = new Publisher($this->client, $this->get(PublicationRepository::class), new CanonicalJson(), $this->get(Context::class), new FileUploader($this->client, $this->get(FileDigests::class)));
        $run = new ScheduledRun(
            $this->get(DueSelector::class),
            $this->get(PageMapper::class),
            $publisher,
            $this->get(PublicationRepository::class),
            $this->get(PageChainReader::class),
            new CanonicalJson(),
            $this->get(Registry::class),
            $this->get(LockFactory::class),
            $this->get(ExtensionConfiguration::class),
            $this->get(Context::class),
            new QueueSender(
                $this->get(QueueRepository::class),
                $this->get(PageMapper::class),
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

        return $run->run($this->get(SiteFinder::class)->getSiteByIdentifier($site), $this->target($site));
    }

    private function waiting(int $uid): void
    {
        $this->get(PublicationRepository::class)->recordWait(
            new RecordReference('pages', $uid),
            $this->target(),
            $this->id('pages', $uid),
            PublicationKind::Page,
            new \DateTimeImmutable('-1 minute'),
        );
    }

    /**
     * @return list<array{string, string}>
     */
    private function requests(): array
    {
        return array_map(static fn(array $request): array => [$request[0], $request[2]], $this->client->requests);
    }

    #[Test]
    public function pagesPublishedByTheRunCarryTheirItemsInFrontOfAllPages(): void
    {
        $this->waiting(602);
        $this->waiting(601);

        $report = $this->scheduledRun();

        // pages of the same depth keep the order in which they were selected
        self::assertSame([
            ['batch:publishItem', $this->id('tx_fortlettest_contact', 11)],
            ['batch:publishItem', $this->id('tx_fortlettest_contact', 12)],
            ['batch:publishPage', $this->id('pages', 602)],
            ['batch:publishPage', $this->id('pages', 601)],
        ], $this->requests());
        self::assertSame(2, $report->published);
        self::assertSame([], $report->failures);
        self::assertTrue((bool)$this->get(PublicationRepository::class)->find(new RecordReference('tx_fortlettest_contact', 12), 'preview')?->isPublished());
    }

    #[Test]
    public function aFailedItemIsReported(): void
    {
        $this->waiting(602);
        $this->client->willAnswer(Outcome::rejected(400, 'email is invalid'));

        $report = $this->scheduledRun();

        self::assertSame(1, $report->published);
        self::assertSame([['item ' . $this->id('tx_fortlettest_contact', 11), 'rejected: email is invalid']], $report->failures);
    }

    #[Test]
    public function itemsOfHiddenAndDeletedRecordsAreRemovedAfterThePages(): void
    {
        $repository = $this->get(PublicationRepository::class);
        foreach ([11, 12] as $uid) {
            $repository->recordSuccess(new RecordReference('tx_fortlettest_contact', $uid), $this->target(), $this->id('tx_fortlettest_contact', $uid), PublicationKind::Item, 'sent', new \DateTimeImmutable('-1 hour'));
        }
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_fortlettest_contact');
        $connection->update('tx_fortlettest_contact', ['hidden' => 1], ['uid' => 12]);
        $this->waiting(602);

        $report = $this->scheduledRun();

        // Ada's recorded checksum is not hers, so she is sent with the page
        self::assertSame([
            ['batch:publishItem', $this->id('tx_fortlettest_contact', 11)],
            ['batch:publishPage', $this->id('pages', 602)],
            ['batch:removeItem', $this->id('tx_fortlettest_contact', 12)],
        ], $this->requests());
        self::assertSame(1, $report->removedItems);
        self::assertNull($repository->find(new RecordReference('tx_fortlettest_contact', 12), 'preview'));
        self::assertNotNull($repository->find(new RecordReference('tx_fortlettest_contact', 11), 'preview'), 'a visible contact stays');
    }

    #[Test]
    public function aFailedRemovalIsReportedAndTheItemStaysRecorded(): void
    {
        $repository = $this->get(PublicationRepository::class);
        $repository->recordSuccess(new RecordReference('tx_fortlettest_contact', 99), $this->target(), $this->id('tx_fortlettest_contact', 99), PublicationKind::Item, 'sent', new \DateTimeImmutable('-1 hour'));
        $this->client->willAnswer(Outcome::failed(500, 'down'));

        $report = $this->scheduledRun();

        self::assertSame(0, $report->removedItems);
        self::assertSame([['item ' . $this->id('tx_fortlettest_contact', 99), 'failed: down']], $report->failures);
        self::assertTrue((bool)$repository->find(new RecordReference('tx_fortlettest_contact', 99), 'preview')?->isPublished());
    }

    private function publishedItem(string $site, int $contact): void
    {
        $this->get(PublicationRepository::class)->recordSuccess(
            new RecordReference('tx_fortlettest_contact', $contact),
            $this->target($site),
            sprintf('c0000000-0000-5000-8000-%012d', $contact),
            PublicationKind::Item,
            'checksum',
            new \DateTimeImmutable('-1 day'),
        );
    }

    #[Test]
    public function anItemThatFollowsPagesAndThatNoPageUsesIsRemoved(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/follow.csv');
        $this->publishedItem('follow', 23);

        $report = $this->scheduledRun('follow');

        self::assertSame([['batch:removeItem', 'c0000000-0000-5000-8000-000000000023']], $this->requests());
        self::assertSame(1, $report->removedItems);
        self::assertFalse($report->itemsNotRecorded);
        self::assertNull($this->get(PublicationRepository::class)->find(new RecordReference('tx_fortlettest_contact', 23), 'preview'));
    }

    #[Test]
    public function unusedItemsStayWhileReferencesAreNotRecorded(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/follow.csv');
        $this->publishedItem('follow', 23);
        // a page published before the references were recorded
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('pages', 653), $this->target('follow'), 'c0000000-0000-5000-8000-000000000653', PublicationKind::Page, 'checksum', new \DateTimeImmutable('-1 day'));

        $report = $this->scheduledRun('follow');

        self::assertSame([], $this->requests());
        self::assertTrue($report->itemsNotRecorded);
        self::assertNotNull($this->get(PublicationRepository::class)->find(new RecordReference('tx_fortlettest_contact', 23), 'preview'));
    }

    #[Test]
    public function anOwnItemThatNoPageUsesStays(): void
    {
        $this->publishedItem('items', 11);

        $report = $this->scheduledRun();

        self::assertSame([], $this->requests());
        self::assertSame(0, $report->removedItems);
        self::assertFalse($report->itemsNotRecorded);
    }
}
