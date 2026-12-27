<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Controller;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Controller\QueueController;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Counting and enqueueing the pages the publishing module lists with a filter.
 */
final class ListedQueueTest extends FunctionalTestCase
{
    private const NOW = 1797000000;
    private const ADMIN = 1;
    private const EDITOR = 2;

    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/subtree.csv');
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . self::NOW)));
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')
            ->update('pages', ['tstamp' => self::NOW - 1000], ['deleted' => 0]);
    }

    /**
     * @param array<string, int|string> $body
     * @return array{int, array<string, mixed>}
     */
    private function request(int $user, array $body): array
    {
        $this->setUpBackendUser($user);
        $response = $this->get(QueueController::class)->handle(
            (new ServerRequest('https://www.example.org/typo3/ajax/fortlet-publisher/queue', 'POST'))->withParsedBody($body),
        );
        $json = json_decode((string)$response->getBody(), true);
        self::assertIsArray($json);

        /** @var array<string, mixed> $json */
        return [$response->getStatusCode(), $json];
    }

    private function target(string $identifier): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get($identifier);
        self::assertNotNull($target);

        return $target;
    }

    private function published(string $target, int ...$uids): void
    {
        foreach ($uids as $uid) {
            $this->get(PublicationRepository::class)->recordSuccess(
                new RecordReference('pages', $uid),
                $this->target($target),
                'id-' . $uid,
                PublicationKind::Page,
                'checksum',
                new \DateTimeImmutable('@' . (self::NOW - 500)),
            );
        }
    }

    private function edited(int ...$uids): void
    {
        foreach ($uids as $uid) {
            $this->get(ConnectionPool::class)->getConnectionForTable('pages')
                ->update('pages', ['tstamp' => self::NOW - 100], ['uid' => $uid]);
        }
    }

    #[Test]
    public function countGivesTheListedPagesAndThoseLeftOut(): void
    {
        [$status, $json] = $this->request(self::ADMIN, ['action' => 'countListed', 'page' => 500, 'target' => 'preview', 'depth' => 0, 'states' => 'notPublished']);

        self::assertSame(200, $status);
        self::assertIsArray($json['labels']);
        self::assertSame('Publish the listed pages below "Services" to Preview', $json['labels']['title']);
        self::assertSame('The filter lists 13 page(s).', $json['labels']['depth']);
        self::assertIsArray($json['depths']);
        self::assertCount(1, $json['depths']);
        $depth = $json['depths'][0];
        self::assertIsArray($depth);
        self::assertSame(9, $depth['pages']);
        self::assertSame(
            [
                ['label' => 'below a hidden page', 'count' => 2],
                ['label' => 'hidden', 'count' => 1],
                ['label' => 'below a shortcut, link or other page type that is not published', 'count' => 1],
            ],
            $depth['leftOut'],
        );
        self::assertIsArray($json['above']);
        self::assertSame([], $this->get(QueueRepository::class)->jobs(null, new \DateTimeImmutable('@0')), 'counting queues nothing');
    }

    #[Test]
    public function enqueueQueuesExactlyTheListedPagesAsAJobOfChosenPages(): void
    {
        $this->published('preview', 1, 500, 501, 504, 513);
        $this->edited(501, 504);

        [$status, $json] = $this->request(self::ADMIN, ['action' => 'enqueueListed', 'page' => 500, 'target' => 'preview', 'depth' => 0, 'states' => 'edited']);

        self::assertSame(200, $status);
        self::assertTrue($json['success']);
        self::assertIsString($json['message']);
        self::assertStringStartsWith('2 page(s) queued for publication on Preview.', $json['message']);
        $jobs = $this->get(QueueRepository::class)->jobs(null, new \DateTimeImmutable('@0'));
        self::assertCount(1, $jobs);
        self::assertSame([500, 0, QueueAction::Publish, 2, true], [$jobs[0]->page, $jobs[0]->depth, $jobs[0]->action, $jobs[0]->total, $jobs[0]->selection]);
        self::assertSame([501, 504], array_map(static fn($entry): int => $entry->page, $this->get(QueueRepository::class)->queued('main', 'preview')));
    }

    #[Test]
    public function enqueueReadsTheStatesAgain(): void
    {
        $this->published('preview', 1, 500, 501, 504);
        $this->edited(501, 504);
        // published again after the list was shown
        $this->published('preview', 504);
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_fortletpublisher_publication')
            ->update('tx_fortletpublisher_publication', ['published_at' => self::NOW], ['source_uid' => 504]);

        [, $json] = $this->request(self::ADMIN, ['action' => 'enqueueListed', 'page' => 500, 'target' => 'preview', 'depth' => 0, 'states' => 'edited']);

        self::assertIsString($json['message']);
        self::assertStringStartsWith('1 page(s) queued', $json['message']);
    }

    #[Test]
    public function pagesAboveCanBeIncluded(): void
    {
        $this->published('preview', 501);
        $this->edited(501);

        [, $count] = $this->request(self::ADMIN, ['action' => 'countListed', 'page' => 500, 'target' => 'preview', 'depth' => 1, 'states' => 'edited']);
        self::assertIsArray($count['above']);
        self::assertSame([['title' => 'Home', 'reason' => '']], $count['above']['pages']);

        $this->request(self::ADMIN, ['action' => 'enqueueListed', 'page' => 500, 'target' => 'preview', 'depth' => 1, 'states' => 'edited', 'above' => '1']);

        $entries = $this->get(QueueRepository::class)->queued('main', 'preview');
        self::assertSame([1, 501], array_map(static fn($entry): int => $entry->page, $entries), 'the page above is sent first');
    }

    #[Test]
    public function nothingListedThatCanBePublishedIsRefused(): void
    {
        $this->get(PublicationRepository::class)->recordFailure(
            new RecordReference('pages', 502),
            $this->target('preview'),
            'id-502',
            PublicationKind::Page,
            Outcome::rejected(400, 'Invalid page', []),
            new \DateTimeImmutable('@' . self::NOW),
        );

        [$status, $json] = $this->request(self::ADMIN, ['action' => 'enqueueListed', 'page' => 500, 'target' => 'preview', 'depth' => 1, 'states' => 'failed']);

        self::assertSame(400, $status);
        self::assertSame('None of the listed pages can be published.', $json['message'], 'the failed page is hidden');
        self::assertSame([], $this->get(QueueRepository::class)->jobs(null, new \DateTimeImmutable('@0')));
    }

    #[Test]
    public function requestsWithoutFilterOrPermissionAreRefused(): void
    {
        [$status] = $this->request(self::ADMIN, ['action' => 'countListed', 'page' => 500, 'target' => 'preview', 'depth' => 1]);
        self::assertSame(400, $status, 'without states');

        [$status] = $this->request(self::EDITOR, ['action' => 'enqueueListed', 'page' => 500, 'target' => 'production', 'depth' => 1, 'states' => 'notPublished']);
        self::assertSame(403, $status, 'the editor may not publish to Production');

        [$status] = $this->request(self::EDITOR, ['action' => 'enqueueListed', 'page' => 513, 'target' => 'preview', 'depth' => 1, 'states' => 'notPublished']);
        self::assertSame(403, $status, 'the editor may not show the page');
        self::assertSame([], $this->get(QueueRepository::class)->jobs(null, new \DateTimeImmutable('@0')));
    }

    #[Test]
    public function toolbarNamesAJobOfChosenPages(): void
    {
        $this->get(QueueRepository::class)->enqueue('main', 'preview', 500, 0, QueueAction::Publish, self::EDITOR, [501 => 1, 504 => 2], new \DateTimeImmutable('@' . self::NOW), '', true);

        [, $json] = $this->request(self::EDITOR, ['action' => 'jobs']);

        self::assertIsArray($json['jobs']);
        $job = $json['jobs'][0];
        self::assertIsArray($job);
        self::assertSame('Publish 2 chosen pages below "Services" to Preview', $job['title']);
        self::assertSame('chosen pages', $job['depth']);
    }
}
