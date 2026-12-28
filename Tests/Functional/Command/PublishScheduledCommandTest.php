<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Command;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Command\PublishScheduledCommand;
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
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use Dwenzel\FortletPublisher\Queue\QueueSender;
use Dwenzel\FortletPublisher\Scheduling\DueSelector;
use Dwenzel\FortletPublisher\Scheduling\GoneItems;
use Dwenzel\FortletPublisher\Scheduling\ScheduledRun;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PublishScheduledCommandTest extends FunctionalTestCase
{
    private const NAMESPACE = '3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10';
    private const FIRST_RUN = 1776254400;
    private const STARTS_AT = 1776672000;
    private const LATER = 1776672300;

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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/time-windows.csv');
        $this->client = new FakeTargetClient();
        $this->at(self::FIRST_RUN);
    }

    private function at(int $timestamp): void
    {
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . $timestamp)));
    }

    private function target(string $identifier): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get($identifier);
        self::assertNotNull($target);

        return $target;
    }

    private function id(int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, 'pages', $uid);
    }

    private function published(int $uid, string $target): void
    {
        $this->get(PublicationRepository::class)->recordSuccess(
            new RecordReference('pages', $uid),
            $this->target($target),
            $this->id($uid),
            PublicationKind::Page,
            'sent',
            new \DateTimeImmutable('@' . (self::FIRST_RUN - 3600)),
        );
    }

    /**
     * @param array<string, string> $arguments
     * @return array{int, string}
     */
    private function command(array $arguments): array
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
        $tester = new CommandTester(new PublishScheduledCommand($this->get(SiteFinder::class), $this->get(TargetRegistry::class), $run));
        $status = $tester->execute($arguments);

        return [$status, (string)preg_replace('/\s+/', ' ', $tester->getDisplay())];
    }

    private function endOffer(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['endtime' => self::STARTS_AT], ['uid' => 303]);
    }

    #[Test]
    public function reportsCountsPerTarget(): void
    {
        $this->endOffer();
        $this->published(303, 'preview');
        $this->published(304, 'preview');
        $this->command(['site' => 'main', 'target' => 'preview']);
        $this->at(self::LATER);

        [$status, $display] = $this->command(['site' => 'main', 'target' => 'preview']);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('main Preview 0 2 0 0 0 0 0', $display);
        self::assertStringNotContainsString('key-preview', $display);
    }

    #[Test]
    public function oneTargetActsOnlyOnThatTarget(): void
    {
        $this->endOffer();
        $this->published(303, 'preview');
        $this->published(303, 'production');
        $this->command(['site' => 'main']);
        $this->at(self::LATER);

        $this->command(['site' => 'main', 'target' => 'preview']);

        self::assertSame([['batch:removePage', 'preview', $this->id(303), null]], $this->client->requests);
    }

    #[Test]
    public function failuresGiveTheErrorExitCodeWithoutTheKey(): void
    {
        $this->endOffer();
        $this->published(303, 'preview');
        $this->command(['site' => 'main', 'target' => 'preview']);
        $this->at(self::LATER);
        $this->client->batchFailures = [Outcome::failed(null, 'Target "preview" (https://preview.example.org) could not be reached')];

        [$status, $display] = $this->command(['site' => 'main', 'target' => 'preview']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('"Offer" (303): failed: Target "preview"', $display);
        self::assertStringContainsString('the next run sends its entries again', $display);
        self::assertStringNotContainsString('key-preview', $display);
    }

    #[Test]
    public function unknownSiteOrTargetIsAnError(): void
    {
        self::assertSame(Command::FAILURE, $this->command(['site' => 'nowhere'])[0]);
        self::assertSame(Command::FAILURE, $this->command(['site' => 'main', 'target' => 'nowhere'])[0]);
        self::assertSame([], $this->client->requests);
    }

    #[Test]
    public function allSitesAndTargetsWhenLeftOut(): void
    {
        [$status, $display] = $this->command([]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('main Preview 0 0 0 0 0 0 0', $display);
        self::assertStringContainsString('main Production 0 0 0 0 0 0 0', $display);
    }

    #[Test]
    public function reportsQueuedEntriesWithTheirFailures(): void
    {
        $this->get(QueueRepository::class)->enqueue('main', 'preview', 2, 1, QueueAction::Publish, 1, [2 => 0, 3 => 1], new \DateTimeImmutable('@' . self::FIRST_RUN));
        $this->client->willAnswer(Outcome::success(201), Outcome::rejected(400, 'Invalid page'));

        [$status, $display] = $this->command(['site' => 'main', 'target' => 'preview']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('main Preview 0 0 0 0 2 1 1', $display);
        self::assertStringContainsString('"Team" (3): rejected: Invalid page', $display);
    }

    #[Test]
    public function reportsRemovedItems(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/items.csv');
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('items')->get('preview');
        self::assertNotNull($target);
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('tx_fortlettest_contact', 99), $target, 'gone', PublicationKind::Item, 'sent', new \DateTimeImmutable('@' . (self::FIRST_RUN - 60)));

        [$status, $display] = $this->command(['site' => 'items', 'target' => 'preview']);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('Removed items', $display);
        self::assertStringContainsString('items Preview 0 0 0 1 0 0 0', $display);
        self::assertSame([['batch:removeItem', 'gone']], array_map(static fn(array $request): array => [$request[0], $request[2]], $this->client->requests));
    }

    #[Test]
    public function reportsTargetsWhoseReferencesNeedToBeRebuilt(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/follow.csv');
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('follow')->get('preview');
        self::assertNotNull($target);
        // a page published before the references were recorded
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('pages', 651), $target, 'team', PublicationKind::Page, 'sent', new \DateTimeImmutable('@' . (self::FIRST_RUN - 60)));

        [$status, $display] = $this->command(['site' => 'follow', 'target' => 'preview']);

        self::assertSame(Command::SUCCESS, $status);
        $display = str_replace(' ! ', ' ', $display);
        self::assertStringContainsString('follow / Preview: the references of the published pages need to be rebuilt (fortlet:usage:rebuild)', $display);
    }
}
