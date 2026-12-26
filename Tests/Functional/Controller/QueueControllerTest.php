<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Controller;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Controller\QueueController;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Queue\EntryState;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class QueueControllerTest extends FunctionalTestCase
{
    private const NOW = 1797000000;
    private const ADMIN = 1;
    private const EDITOR = 2;
    private const OTHER = 3;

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

    #[Test]
    public function countGivesPagesAndReasonsPerDepth(): void
    {
        [$status, $json] = $this->request(self::ADMIN, ['action' => 'count', 'page' => 500, 'target' => 'preview', 'kind' => 'publish']);

        self::assertSame(200, $status);
        $depths = $json['depths'];
        self::assertIsArray($depths);
        self::assertSame([1, 2, 3, 4, 0], array_column($depths, 'depth'));
        self::assertSame([3, 6, 7, 8, 9], array_column($depths, 'pages'));
        self::assertSame(['1 level(s)', '2 level(s)', '3 level(s)', '4 level(s)', 'all levels'], array_column($depths, 'label'));
        $all = $depths[4];
        self::assertIsArray($all);
        self::assertSame('9 page(s)', $all['summary']);
        self::assertIsArray($json['labels']);
        self::assertSame('Publish "Services" with subpages to Preview', $json['labels']['title']);
        self::assertSame(
            [
                ['label' => 'folders, shortcuts, links and other page types that are not published', 'count' => 2],
                ['label' => 'below a hidden page', 'count' => 2],
                ['label' => 'hidden', 'count' => 1],
                ['label' => 'below a shortcut, link or other page type that is not published', 'count' => 1],
            ],
            $all['leftOut'],
        );
        self::assertSame([], $this->get(QueueRepository::class)->jobs(null, new \DateTimeImmutable('@0')), 'counting queues nothing');
    }

    #[Test]
    public function enqueueRecordsTheJobForTheDepth(): void
    {
        [$status, $json] = $this->request(self::EDITOR, ['action' => 'enqueue', 'page' => 500, 'target' => 'preview', 'kind' => 'publish', 'depth' => 2]);

        self::assertSame(200, $status);
        self::assertTrue($json['success']);
        self::assertIsString($json['message']);
        self::assertStringStartsWith('4 page(s) queued for publication on Preview.', $json['message']);
        $jobs = $this->get(QueueRepository::class)->jobs(null, new \DateTimeImmutable('@0'));
        self::assertCount(1, $jobs);
        self::assertSame([500, 2, QueueAction::Publish, self::EDITOR, 4], [$jobs[0]->page, $jobs[0]->depth, $jobs[0]->action, $jobs[0]->user, $jobs[0]->total]);
    }

    private function published(int ...$uids): void
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get('preview');
        self::assertNotNull($target);
        foreach ($uids as $uid) {
            $this->get(PublicationRepository::class)->recordSuccess(
                new RecordReference('pages', $uid),
                $target,
                'id-' . $uid,
                PublicationKind::Page,
                'checksum',
                new \DateTimeImmutable('@' . self::NOW),
            );
        }
    }

    #[Test]
    public function countNamesThePagesAboveThatAreNotOnTheTarget(): void
    {
        [, $json] = $this->request(self::ADMIN, ['action' => 'count', 'page' => 504, 'target' => 'preview', 'kind' => 'publish']);

        self::assertSame([
            'note' => 'These pages above are not on Preview, so the target would reject the pages of the job:',
            'pages' => [['title' => 'Offer', 'reason' => ''], ['title' => 'Services', 'reason' => ''], ['title' => 'Home', 'reason' => '']],
            'include' => 'Also publish the 3 page(s) above, before the others',
            'blocked' => '',
        ], $json['above']);
    }

    #[Test]
    public function pagesAboveEndAtTheFirstPageOnTheTarget(): void
    {
        $this->published(1, 500);

        [, $json] = $this->request(self::ADMIN, ['action' => 'count', 'page' => 504, 'target' => 'preview', 'kind' => 'publish']);

        self::assertIsArray($json['above']);
        self::assertSame([['title' => 'Offer', 'reason' => '']], $json['above']['pages']);
    }

    #[Test]
    public function foldersAboveAreSkipped(): void
    {
        $this->published(1);

        [, $json] = $this->request(self::ADMIN, ['action' => 'count', 'page' => 508, 'target' => 'preview', 'kind' => 'publish']);

        self::assertIsArray($json['above']);
        self::assertSame([['title' => 'Services', 'reason' => '']], $json['above']['pages']);
    }

    #[Test]
    public function noNoteWhenThePagesAboveAreOnTheTargetOrForRemoval(): void
    {
        $this->published(1, 500);

        self::assertNull($this->request(self::ADMIN, ['action' => 'count', 'page' => 501, 'target' => 'preview', 'kind' => 'publish'])[1]['above']);
        self::assertNull($this->request(self::ADMIN, ['action' => 'count', 'page' => 504, 'target' => 'preview', 'kind' => 'remove'])[1]['above']);
    }

    #[Test]
    public function pageAboveThatCannotBePublishedIsNamedAndNothingIsOffered(): void
    {
        $this->published(1, 500);

        [, $json] = $this->request(self::ADMIN, ['action' => 'count', 'page' => 505, 'target' => 'preview', 'kind' => 'publish']);

        self::assertSame([
            'note' => 'These pages above are not on Preview, so the target would reject the pages of the job:',
            'pages' => [['title' => 'Archive', 'reason' => 'Hidden pages are not published.']],
            'include' => '',
            'blocked' => 'They cannot be published as they are. Change them first.',
        ], $json['above']);
    }

    #[Test]
    public function enqueueWithThePagesAboveSendsThemFirst(): void
    {
        $this->published(1);

        [$status, $json] = $this->request(self::EDITOR, ['action' => 'enqueue', 'page' => 504, 'target' => 'preview', 'kind' => 'publish', 'depth' => 1, 'above' => '1']);

        self::assertSame(200, $status, (string)json_encode($json));
        $queued = $this->get(QueueRepository::class)->queued('main', 'preview');
        self::assertSame([500 => -2, 501 => -1, 504 => 0, 507 => 1], array_column(array_map(
            static fn($entry): array => ['page' => $entry->page, 'level' => $entry->level],
            $queued,
        ), 'level', 'page'));
        self::assertSame([500, 501, 504, 507], array_map(static fn($entry): int => $entry->page, $queued), 'the farthest page above first');
    }

    #[Test]
    public function pagesAboveThatCannotBePublishedAreNotIncluded(): void
    {
        $this->published(1, 500);

        [$status] = $this->request(self::ADMIN, ['action' => 'enqueue', 'page' => 501, 'target' => 'preview', 'kind' => 'publish', 'depth' => 0, 'above' => '1']);
        self::assertSame(400, $status, 'nothing above to include');
        self::assertSame([], $this->get(QueueRepository::class)->jobs(null, new \DateTimeImmutable('@0')));
    }

    #[Test]
    public function nothingToQueueIsRefused(): void
    {
        [$status, $json] = $this->request(self::ADMIN, ['action' => 'enqueue', 'page' => 500, 'target' => 'preview', 'kind' => 'remove', 'depth' => 0]);

        self::assertSame(400, $status);
        self::assertSame('There is no page to queue at this depth.', $json['message']);
    }

    #[Test]
    public function targetWithoutPermissionIsRefused(): void
    {
        [$status] = $this->request(self::EDITOR, ['action' => 'enqueue', 'page' => 500, 'target' => 'production', 'kind' => 'publish', 'depth' => 0]);
        [$countStatus] = $this->request(self::EDITOR, ['action' => 'count', 'page' => 500, 'target' => 'production', 'kind' => 'publish']);

        self::assertSame([403, 403], [$status, $countStatus]);
        self::assertSame([], $this->get(QueueRepository::class)->jobs(null, new \DateTimeImmutable('@0')));
    }

    #[Test]
    public function badRequestsAreRefused(): void
    {
        self::assertSame(400, $this->request(self::ADMIN, ['action' => 'enqueue', 'page' => 500, 'target' => 'preview', 'kind' => 'publish', 'depth' => 7])[0]);
        self::assertSame(400, $this->request(self::ADMIN, ['action' => 'count', 'page' => 500, 'target' => 'preview', 'kind' => 'archive'])[0]);
        self::assertSame(400, $this->request(self::ADMIN, ['action' => 'unknown'])[0]);
    }

    #[Test]
    public function jobsListsOwnJobsWithProgress(): void
    {
        $queue = $this->get(QueueRepository::class);
        $mine = $queue->enqueue('main', 'preview', 500, 1, QueueAction::Publish, self::EDITOR, [500 => 0, 501 => 1], new \DateTimeImmutable('@' . self::NOW));
        $queue->enqueue('main', 'preview', 2, 0, QueueAction::Remove, self::ADMIN, [2 => 0], new \DateTimeImmutable('@' . self::NOW));
        [$first, $second] = $queue->queued('main', 'preview');
        $queue->mark([$first->uid], EntryState::Sent, new \DateTimeImmutable('@' . self::NOW));
        $queue->mark([$second->uid], EntryState::Failed, new \DateTimeImmutable('@' . self::NOW), 'rejected: Invalid page');

        [$status, $json] = $this->request(self::EDITOR, ['action' => 'jobs']);

        self::assertSame(200, $status);
        self::assertIsArray($json['jobs']);
        self::assertCount(1, $json['jobs']);
        $job = $json['jobs'][0];
        self::assertIsArray($job);
        self::assertSame($mine, $job['uid']);
        self::assertSame('Publish "Services" to Preview', $job['title']);
        self::assertSame('1 of 2 sent', $job['progress'], 'a failed entry is not counted as sent');
        self::assertSame(['1 failed'], $job['details']);
        self::assertSame([['page' => 'Offer', 'reason' => 'rejected: Invalid page']], $job['failures']);
        self::assertSame(1, $json['pending']);

        [, $admin] = $this->request(self::ADMIN, ['action' => 'jobs']);
        self::assertIsArray($admin['jobs']);
        self::assertCount(2, $admin['jobs']);
    }

    #[Test]
    public function editorCancelsOwnJobAndOnlyAdminsOthers(): void
    {
        $queue = $this->get(QueueRepository::class);
        $job = $queue->enqueue('main', 'preview', 500, 1, QueueAction::Publish, self::EDITOR, [500 => 0, 501 => 1], new \DateTimeImmutable('@' . self::NOW));

        self::assertSame(403, $this->request(self::OTHER, ['action' => 'cancel', 'job' => $job])[0]);
        $kept = $queue->find($job);
        self::assertSame(2, $kept?->count(EntryState::Queued));

        [$status, $json] = $this->request(self::EDITOR, ['action' => 'cancel', 'job' => $job]);
        self::assertSame(200, $status);
        self::assertSame('The job was cancelled; 2 page(s) were not sent.', $json['message']);
        $cancelled = $queue->find($job);
        self::assertSame(2, $cancelled?->count(EntryState::Cancelled));

        $other = $queue->enqueue('main', 'preview', 500, 0, QueueAction::Publish, self::EDITOR, [500 => 0], new \DateTimeImmutable('@' . self::NOW));
        self::assertSame(200, $this->request(self::ADMIN, ['action' => 'cancel', 'job' => $other])[0]);
        self::assertSame(404, $this->request(self::ADMIN, ['action' => 'cancel', 'job' => 99999])[0]);
    }
}
