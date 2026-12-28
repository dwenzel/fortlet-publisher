<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Controller;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Controller\QueueController;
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
use Dwenzel\FortletPublisher\Queue\JobEntry;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use Dwenzel\FortletPublisher\Queue\QueueSender;
use Dwenzel\FortletPublisher\Scheduling\RunReport;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Queueing from the translation of a site's root page: a page with pid 0 whose rootline does
 * not reach the root page of its site.
 */
final class TranslatedRootQueueTest extends FunctionalTestCase
{
    private const NOW = 1797000000;
    private const ADMIN = 1;

    protected array $testExtensionsToLoad = [
        'dwenzel/fortlet-publisher',
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Extensions/fortlet_test',
    ];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/translations.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/be_users.csv');
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . self::NOW)));
    }

    /**
     * @param array<string, int|string> $body
     * @return array{int, array<string, mixed>}
     */
    private function request(array $body): array
    {
        $this->setUpBackendUser(self::ADMIN);
        $response = $this->get(QueueController::class)->handle(
            (new ServerRequest('https://translations.example.org/typo3/ajax/fortlet-publisher/queue', 'POST'))->withParsedBody($body),
        );
        $json = json_decode((string)$response->getBody(), true);
        self::assertIsArray($json);

        /** @var array<string, mixed> $json */
        return [$response->getStatusCode(), $json];
    }

    /**
     * @param array<string, mixed> $json
     */
    private static function message(array $json): string
    {
        return is_string($json['message'] ?? null) ? $json['message'] : '';
    }

    /**
     * @param list<int> $uids
     * @return array<int, int> language by page uid
     */
    private function languages(array $uids): array
    {
        $languages = [];
        foreach ($uids as $uid) {
            $row = $this->get(ConnectionPool::class)->getConnectionForTable('pages')
                ->select(['sys_language_uid'], 'pages', ['uid' => $uid])->fetchAssociative();
            self::assertIsArray($row);
            $languages[$uid] = is_numeric($row['sys_language_uid'] ?? null) ? (int)$row['sys_language_uid'] : -1;
        }

        return $languages;
    }

    #[Test]
    public function countFromTheTranslatedRootPageCoversTheTranslations(): void
    {
        [$status, $json] = $this->request(['action' => 'count', 'page' => 9001, 'target' => 'preview', 'kind' => 'publish']);

        self::assertSame(200, $status, self::message($json));
        self::assertTrue($json['success']);
        self::assertIsArray($json['depths']);
        $all = $json['depths'][4];
        self::assertIsArray($all);
        self::assertGreaterThan(1, $all['pages']);
        self::assertNull($json['above'], 'the root page has no page above');
    }

    #[Test]
    public function enqueueFromTheTranslatedRootPageQueuesTheTranslationsOfTheSubtree(): void
    {
        [$status, $json] = $this->request(['action' => 'enqueue', 'page' => 9001, 'target' => 'preview', 'kind' => 'publish', 'depth' => 0]);

        self::assertSame(200, $status, self::message($json));
        $pages = array_map(static fn(JobEntry $entry): int => $entry->page, $this->get(QueueRepository::class)->queued('translations', 'preview'));
        self::assertContains(9001, $pages);
        self::assertContains(9011, $pages);
        self::assertContains(9021, $pages);
        self::assertContains(9091, $pages);
        self::assertSame([1], array_values(array_unique($this->languages($pages))), 'only English translations');
        $jobs = $this->get(QueueRepository::class)->jobs(null, new \DateTimeImmutable('@0'));
        self::assertSame('translations', $jobs[0]->site);
    }

    #[Test]
    public function removalFromTheTranslatedRootPageIsCounted(): void
    {
        [$status, $json] = $this->request(['action' => 'count', 'page' => 9001, 'target' => 'preview', 'kind' => 'remove']);

        self::assertSame(200, $status, self::message($json));
        self::assertTrue($json['success']);
    }

    #[Test]
    public function theRunSendsTheTranslationsWithTheirStartPageFirst(): void
    {
        $this->request(['action' => 'enqueue', 'page' => 9001, 'target' => 'preview', 'kind' => 'publish', 'depth' => 0]);
        $queued = $this->get(QueueRepository::class)->queued('translations', 'preview');
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('translations')->get('preview');
        self::assertNotNull($target);
        $client = new FakeTargetClient();
        $sender = new QueueSender(
            $this->get(QueueRepository::class),
            $this->get(PageMapper::class),
            new Publisher($client, $this->get(PublicationRepository::class), new CanonicalJson(), $this->get(Context::class), new FileUploader($client, $this->get(FileDigests::class))),
            $this->get(PublicationRepository::class),
            $this->get(TargetRegistry::class),
            $this->get(FortletIdGenerator::class),
            new CanonicalJson(),
            $this->get(Context::class),
            $this->get(ReferencedItems::class),
            $this->get(UnusedItems::class),
            $this->get(ItemMapper::class),
        );

        $report = new RunReport($target);
        $sender->send($target, $report, 50);

        self::assertSame([], $this->get(QueueRepository::class)->queued('translations', 'preview'), 'every entry was handled');
        $failed = $this->get(ConnectionPool::class)->getConnectionForTable('tx_fortletpublisher_job_entry')
            ->select(['page', 'reason'], 'tx_fortletpublisher_job_entry', ['state' => EntryState::Failed->value])->fetchAllAssociative();
        self::assertSame([], $failed);
        self::assertSame(9001, $queued[0]->page, 'the start page of the language is sent first');
        self::assertNotNull($this->get(PublicationRepository::class)->find(new RecordReference('pages', 9011), 'preview')?->publishedAt);
    }
}
