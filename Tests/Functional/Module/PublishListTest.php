<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Module;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\FileUsage;
use Dwenzel\FortletPublisher\Module\ListQuery;
use Dwenzel\FortletPublisher\Module\ListState;
use Dwenzel\FortletPublisher\Module\PublishList;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use Dwenzel\FortletPublisher\Queue\SubtreeSelector;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PublishListTest extends FunctionalTestCase
{
    private const ADMIN = 1;
    private const EDITOR = 2;
    private const PUBLISHED_AT = 1797000000;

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
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')
            ->update('pages', ['tstamp' => self::PUBLISHED_AT - 100], ['deleted' => 0]);
    }

    private function target(string $identifier): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get($identifier);
        self::assertNotNull($target);

        return $target;
    }

    private function published(int $uid, string $target): void
    {
        $this->get(PublicationRepository::class)->recordSuccess(
            new RecordReference('pages', $uid),
            $this->target($target),
            'id-' . $uid,
            PublicationKind::Page,
            'checksum',
            new \DateTimeImmutable('@' . self::PUBLISHED_AT),
            new FileUsage(),
        );
    }

    private function failed(int $uid, string $target): void
    {
        $this->get(PublicationRepository::class)->recordFailure(
            new RecordReference('pages', $uid),
            $this->target($target),
            'id-' . $uid,
            PublicationKind::Page,
            Outcome::rejected(400, 'Invalid page', []),
            new \DateTimeImmutable('@' . (self::PUBLISHED_AT + 10)),
        );
    }

    private function edited(int $uid): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')
            ->update('pages', ['tstamp' => self::PUBLISHED_AT + 60], ['uid' => $uid]);
    }

    private function language(): LanguageService
    {
        return $this->get(LanguageServiceFactory::class)->create('en');
    }

    /**
     * @param list<array{uid: int, level: int}> $rows
     * @return array<int, int>
     */
    private static function levels(array $rows): array
    {
        return array_column($rows, 'level', 'uid');
    }

    #[Test]
    public function treeListsPagesInTreeOrderWithoutPagesThatAreNeverPublished(): void
    {
        $tree = $this->get(SubtreeSelector::class)->tree(500, $this->setUpBackendUser(self::ADMIN), 0);

        self::assertSame(
            [500 => 0, 501 => 1, 504 => 2, 507 => 3, 509 => 4, 510 => 5, 502 => 1, 505 => 2, 506 => 2, 508 => 2, 512 => 2, 513 => 1, 514 => 2],
            self::levels($tree),
            'the folder and the shortcut are left out, the pages below them are not',
        );
        self::assertSame('Archive', $tree[6]['title']);
        self::assertTrue($tree[6]['hidden']);
    }

    #[Test]
    public function treeFollowsTheDepth(): void
    {
        $tree = $this->get(SubtreeSelector::class)->tree(500, $this->setUpBackendUser(self::ADMIN), 1);

        self::assertSame([500 => 0, 501 => 1, 502 => 1, 513 => 1], self::levels($tree));
    }

    #[Test]
    public function treeHasOnlyPagesTheUserMayShow(): void
    {
        $tree = $this->get(SubtreeSelector::class)->tree(500, $this->setUpBackendUser(self::EDITOR), 0);

        self::assertArrayNotHasKey(513, self::levels($tree));
        self::assertArrayNotHasKey(514, self::levels($tree));
        self::assertArrayHasKey(510, self::levels($tree));
    }

    #[Test]
    public function treeInALanguageListsTheTranslations(): void
    {
        $tree = $this->get(SubtreeSelector::class)->tree(500, $this->setUpBackendUser(self::ADMIN), 0, 1);

        self::assertSame([['uid' => 516, 'default' => 500, 'level' => 0, 'title' => 'Services (fr)', 'hidden' => false]], $tree);
    }

    #[Test]
    public function targetsAreThoseTheUserMayPublishTo(): void
    {
        $list = $this->get(PublishList::class);

        self::assertSame(['preview', 'production'], array_map(static fn(Target $target): string => $target->identifier, $list->targets(500, 0, $this->setUpBackendUser(self::ADMIN))));
        self::assertSame(['preview'], array_map(static fn(Target $target): string => $target->identifier, $list->targets(500, 0, $this->setUpBackendUser(self::EDITOR))));
        self::assertSame([], $list->targets(500, 1, $this->setUpBackendUser(self::ADMIN)), 'no target publishes the second language');
    }

    #[Test]
    public function rowsCarryTheStatusPerTargetAndTheCountsCoverTheWholeList(): void
    {
        $this->published(500, 'preview');
        $this->published(501, 'preview');
        $this->edited(501);
        $this->failed(502, 'preview');
        $this->published(513, 'production');
        $this->get(QueueRepository::class)->enqueue('main', 'production', 500, 1, QueueAction::Publish, self::ADMIN, [500 => 0], new \DateTimeImmutable());

        $result = $this->get(PublishList::class)->list(new ListQuery(500), $this->setUpBackendUser(self::ADMIN), $this->language());

        self::assertSame([500, 501, 502, 513], array_column($result->rows, 'uid'));
        self::assertSame(4, $result->total);
        $statuses = array_column($result->rows, 'statuses', 'uid');
        self::assertSame(ListState::Published, ListState::of($statuses[500]['preview'])[0]);
        self::assertSame([ListState::NotPublished, ListState::Queued], ListState::of($statuses[500]['production']));
        self::assertSame([ListState::Edited], ListState::of($statuses[501]['preview']));
        self::assertSame([ListState::Failed], ListState::of($statuses[502]['preview']));
        self::assertNull($statuses[513]['preview']);
        self::assertSame(self::PUBLISHED_AT, $statuses[513]['production']?->publishedAt()?->getTimestamp());
        self::assertSame(
            ['notPublished' => 1, 'published' => 1, 'edited' => 1, 'failed' => 1, 'queued' => 0, 'waiting' => 0],
            $result->counts['preview'],
        );
        self::assertSame(
            ['notPublished' => 3, 'published' => 1, 'edited' => 0, 'failed' => 0, 'queued' => 1, 'waiting' => 0],
            $result->counts['production'],
        );
    }

    #[Test]
    public function filterListsThePagesInTheChosenStatesOnTheTarget(): void
    {
        $this->published(500, 'preview');
        $this->published(501, 'preview');
        $this->edited(501);
        $this->failed(502, 'preview');
        $query = new ListQuery(500, 0, 0, 'preview', [ListState::Edited, ListState::Failed]);
        $user = $this->setUpBackendUser(self::ADMIN);

        $result = $this->get(PublishList::class)->list($query, $user, $this->language());

        self::assertSame([501, 502], array_column($result->rows, 'uid'));
        self::assertSame(2, $result->total);
        self::assertSame(1, $result->counts['preview']['published'], 'counts are taken before the filter');
        self::assertSame([501 => 1, 502 => 1], $this->get(PublishList::class)->listed($query, $user, $this->language()));
    }

    #[Test]
    public function listedIsEmptyWithoutAFilterOrForATargetTheUserMayNotPublishTo(): void
    {
        $list = $this->get(PublishList::class);

        self::assertSame([], $list->listed(new ListQuery(500, 0), $this->setUpBackendUser(self::ADMIN), $this->language()));
        self::assertSame([], $list->listed(new ListQuery(500, 0, 0, 'production', [ListState::NotPublished]), $this->setUpBackendUser(self::EDITOR), $this->language()));
    }

    #[Test]
    public function rowsArePaged(): void
    {
        $rows = [];
        for ($uid = 600; $uid < 750; $uid++) {
            $rows[] = ['uid' => $uid, 'pid' => 500, 'title' => 'Page ' . $uid, 'slug' => '/p' . $uid, 'doktype' => 1, 'sorting' => $uid, 'perms_everybody' => 1];
        }
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        foreach ($rows as $row) {
            $connection->insert('pages', $row);
        }
        $user = $this->setUpBackendUser(self::ADMIN);
        $list = $this->get(PublishList::class);

        $first = $list->list(new ListQuery(500), $user, $this->language());
        $second = $list->list(new ListQuery(500, 1, 0, '', [], 2), $user, $this->language());
        $beyond = $list->list(new ListQuery(500, 1, 0, '', [], 9), $user, $this->language());

        self::assertSame(154, $first->total);
        self::assertSame(2, $first->rowsPages());
        self::assertCount(100, $first->rows);
        self::assertCount(54, $second->rows);
        self::assertSame(2, $beyond->rowsPage, 'a page of rows beyond the last shows the last');
    }

    #[Test]
    public function queryFromParametersFallsBackToDefaults(): void
    {
        $query = ListQuery::fromParameters(500, ['depth' => '7', 'language' => '-1', 'states' => 'edited,unknown,failed', 'target' => 'preview', 'rowsPage' => '0']);

        self::assertSame(1, $query->depth);
        self::assertSame(0, $query->language);
        self::assertSame(['edited', 'failed'], $query->stateValues());
        self::assertSame(1, $query->rowsPage);
        self::assertTrue($query->isFiltered());
        self::assertSame(0, ListQuery::fromParameters(500, ['depth' => '0'])->depth);
    }
}
