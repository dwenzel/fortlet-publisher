<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Scheduling;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\PageChainReader;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Publication\ReferencedItems;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use Dwenzel\FortletPublisher\Queue\QueueSender;
use Dwenzel\FortletPublisher\Scheduling\DueSelector;
use Dwenzel\FortletPublisher\Scheduling\RunReport;
use Dwenzel\FortletPublisher\Scheduling\ScheduledRun;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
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

    private function target(): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('items')->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    private function id(string $table, int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, $table, $uid);
    }

    private function scheduledRun(): RunReport
    {
        $publisher = new Publisher($this->client, $this->get(PublicationRepository::class), new CanonicalJson(), $this->get(Context::class));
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
            ),
            $this->get(ReferencedItems::class),
        );

        return $run->run($this->get(SiteFinder::class)->getSiteByIdentifier('items'), $this->target());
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
}
