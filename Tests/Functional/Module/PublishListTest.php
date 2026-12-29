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
use Dwenzel\FortletPublisher\Module\RowKind;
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
    public function treeHasAllPagesInTreeOrderAndMarksThoseThatAreNeverPublished(): void
    {
        $tree = $this->get(SubtreeSelector::class)->tree(500, $this->setUpBackendUser(self::ADMIN), 0);

        self::assertSame(
            [500 => 0, 501 => 1, 504 => 2, 507 => 3, 509 => 4, 510 => 5, 502 => 1, 505 => 2, 506 => 2, 503 => 1, 508 => 2, 511 => 1, 512 => 2, 513 => 1, 514 => 2],
            self::levels($tree),
        );
        $listed = array_column($tree, 'listed', 'uid');
        self::assertFalse($listed[503], 'the folder is not listed');
        self::assertFalse($listed[511], 'the link page is not listed');
        self::assertTrue($listed[508], 'the page in the folder is');
        self::assertSame('Archive', $tree[6]['title']);
        self::assertTrue($tree[6]['hidden']);
        self::assertSame(1, $tree[6]['record']['hidden'] ?? null, 'the full record, for the page icon');
    }

    #[Test]
    public function treeFollowsTheDepth(): void
    {
        $tree = $this->get(SubtreeSelector::class)->tree(500, $this->setUpBackendUser(self::ADMIN), 1);

        self::assertSame([500 => 0, 501 => 1, 502 => 1, 503 => 1, 511 => 1, 513 => 1], self::levels($tree));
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

        self::assertSame(['uid' => 516, 'default' => 500, 'level' => 0, 'title' => 'Services (fr)', 'hidden' => false, 'listed' => true], array_diff_key($tree[0], ['record' => true]));
        self::assertSame(516, $tree[0]['record']['uid'] ?? null);
        self::assertSame([], array_filter(array_slice($tree, 1), static fn(array $row): bool => $row['listed']), 'pages without a translation are not listed');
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

        self::assertSame([500, 501, 502], array_column($result->rows, 'uid'), 'the page above is shown for context');
        self::assertSame([RowKind::Context, RowKind::Page, RowKind::Page], array_column($result->rows, 'kind'));
        self::assertSame(3, $result->total);
        self::assertSame(2, $result->listed);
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
    public function treeIsCutAtTheLimitAndCountsCoverAllPages(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        for ($uid = 600; $uid < 1650; $uid++) {
            $connection->insert('pages', ['uid' => $uid, 'pid' => 500, 'title' => 'Page ' . $uid, 'slug' => '/p' . $uid, 'doktype' => 1, 'sorting' => 2000 + $uid, 'perms_everybody' => 1]);
        }

        $result = $this->get(PublishList::class)->list(new ListQuery(500), $this->setUpBackendUser(self::ADMIN), $this->language());

        self::assertCount(ListQuery::LIMIT, $result->rows);
        self::assertSame(1054, $result->total);
        self::assertTrue($result->isCut());
        self::assertSame(1054, $result->counts['preview']['notPublished']);
        self::assertSame(1054, $result->listed);
    }

    #[Test]
    public function folderIsShownAsStructureOnlyWithListedPagesBelowIt(): void
    {
        $user = $this->setUpBackendUser(self::ADMIN);
        $list = $this->get(PublishList::class);

        $oneLevel = $list->list(new ListQuery(500), $user, $this->language());
        $allLevels = $list->list(new ListQuery(500, 0), $user, $this->language());

        self::assertNotContains(503, array_column($oneLevel->rows, 'uid'), 'nothing listed below the folder within one level');
        $kinds = array_column($allLevels->rows, 'kind', 'uid');
        self::assertSame(RowKind::Structure, $kinds[503]);
        self::assertSame(RowKind::Structure, $kinds[511]);
        self::assertSame(RowKind::Page, $kinds[508]);
        self::assertSame(13, $allLevels->counts['preview']['notPublished'], 'the folder and the link page are not counted');
        self::assertSame([], array_column($allLevels->rows, 'statuses', 'uid')[503]);
    }

    #[Test]
    public function rowsCarryTheTreeLines(): void
    {
        $result = $this->get(PublishList::class)->list(new ListQuery(500, 0), $this->setUpBackendUser(self::ADMIN), $this->language());

        $rows = array_column($result->rows, null, 'uid');
        self::assertSame([[], false], [$rows[501]['lines'], $rows[501]['last']]);
        self::assertSame([[true], true], [$rows[504]['lines'], $rows[504]['last']], 'below "Offer", whose siblings follow');
        self::assertSame([[true, false, false], true], [$rows[509]['lines'], $rows[509]['last']]);
        self::assertSame([[], true], [$rows[513]['lines'], $rows[513]['last']], 'the last page below "Services"');
        self::assertSame([[false], true], [$rows[514]['lines'], $rows[514]['last']]);
    }

    #[Test]
    public function rowsSayWhetherSubpagesAreOnTheTarget(): void
    {
        $this->published(500, 'preview');
        $this->published(501, 'preview');
        $this->published(504, 'preview');
        $this->published(502, 'preview');

        $result = $this->get(PublishList::class)->list(new ListQuery(500, 1, 0, 'preview'), $this->setUpBackendUser(self::ADMIN), $this->language());

        $below = array_column($result->rows, 'publishedBelow', 'uid');
        self::assertTrue($below[500]);
        self::assertTrue($below[501], 'its subpage is on the target, though not shown at this depth');
        self::assertFalse($below[502]);
        self::assertFalse($below[513], 'not on the target itself');
    }

    #[Test]
    public function queryFromParametersFallsBackToDefaults(): void
    {
        $query = ListQuery::fromParameters(500, ['depth' => '7', 'language' => '-1', 'states' => 'edited,unknown,failed', 'target' => 'preview']);

        self::assertSame(1, $query->depth);
        self::assertSame(0, $query->language);
        self::assertSame(['edited', 'failed'], $query->stateValues());
        self::assertTrue($query->isFiltered());
        self::assertSame(0, ListQuery::fromParameters(500, ['depth' => '0'])->depth);
    }

    #[Test]
    public function shortcutIsShownAsAPageWithItsStateAndCounted(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['doktype' => 4, 'shortcut_mode' => 1], ['uid' => 511]);
        $user = $this->setUpBackendUser(self::ADMIN);

        $allLevels = $this->get(PublishList::class)->list(new ListQuery(500, 0), $user, $this->language());

        $kinds = array_column($allLevels->rows, 'kind', 'uid');
        self::assertSame(RowKind::Page, $kinds[511]);
        self::assertSame(RowKind::Page, $kinds[512]);
        self::assertArrayHasKey('preview', array_column($allLevels->rows, 'statuses', 'uid')[511]);
        self::assertSame(14, $allLevels->counts['preview']['notPublished'], 'the shortcut is counted, one more than with the link page');
    }
}
