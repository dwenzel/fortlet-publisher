<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Queue;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\SubtreeSelector;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SubtreeSelectorTest extends FunctionalTestCase
{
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
    }

    private function user(int $uid): BackendUserAuthentication
    {
        return $this->setUpBackendUser($uid);
    }

    /**
     * @param array<int, int> $pages
     * @return array<int, int>
     */
    private static function sorted(array $pages): array
    {
        ksort($pages);

        return $pages;
    }

    #[Test]
    public function publishingCoversPublishablePagesAndCountsTheOthersPerReason(): void
    {
        $subtree = $this->get(SubtreeSelector::class)->select(500, QueueAction::Publish, 'preview', $this->user(self::ADMIN));

        self::assertSame(
            [500 => 0, 501 => 1, 504 => 2, 507 => 3, 508 => 2, 509 => 4, 510 => 5, 513 => 1, 514 => 2],
            self::sorted($subtree->pages(0)),
        );
        self::assertSame(['pageType' => 2, 'hiddenAncestor' => 2, 'hidden' => 1, 'ancestorType' => 1], $subtree->leftOut(0));
    }

    #[Test]
    public function depthLimitsThePagesAndTheReasons(): void
    {
        $subtree = $this->get(SubtreeSelector::class)->select(500, QueueAction::Publish, 'preview', $this->user(self::ADMIN));

        self::assertSame([500 => 0, 501 => 1, 513 => 1], self::sorted($subtree->pages(1)));
        self::assertSame(['pageType' => 2, 'hidden' => 1], $subtree->leftOut(1));
        self::assertSame([500, 501, 504, 507, 508, 509, 513, 514], array_keys(self::sorted($subtree->pages(4))));

        $limited = $this->get(SubtreeSelector::class)->select(500, QueueAction::Publish, 'preview', $this->user(self::ADMIN), 2);
        self::assertSame($subtree->pages(2), $limited->pages(0), 'walking only two levels gives the same pages');
    }

    #[Test]
    public function editorGetsOnlyPagesItMayShow(): void
    {
        $subtree = $this->get(SubtreeSelector::class)->select(500, QueueAction::Publish, 'preview', $this->user(self::EDITOR));

        self::assertSame([500, 501, 504, 507, 508, 509, 510], array_keys(self::sorted($subtree->pages(0))));
    }

    #[Test]
    public function pageOutsideTheMountsCoversNothing(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('be_groups')->update('be_groups', ['db_mountpoints' => '20'], ['uid' => 1]);

        $subtree = $this->get(SubtreeSelector::class)->select(500, QueueAction::Publish, 'preview', $this->user(self::EDITOR));

        self::assertSame([], $subtree->pages(0));
        self::assertSame([SubtreeSelector::NO_ACCESS => 1], $subtree->leftOut(0));
    }

    #[Test]
    public function removalCoversPagesPublishedOrWaitingOnTheTarget(): void
    {
        $repository = $this->get(PublicationRepository::class);
        $preview = new Target('main', 'preview', 'Preview', 'https://preview.example.org', 'k1');
        $production = new Target('main', 'production', 'Production', 'https://fortlet.example.org', 'k2');
        $at = new \DateTimeImmutable('@1797000000');
        $repository->recordSuccess(new RecordReference('pages', 500), $preview, 'id-500', PublicationKind::Page, 'c', $at);
        $repository->recordSuccess(new RecordReference('pages', 502), $preview, 'id-502', PublicationKind::Page, 'c', $at);
        $repository->recordWait(new RecordReference('pages', 504), $preview, 'id-504', PublicationKind::Page, $at);
        $repository->recordSuccess(new RecordReference('pages', 501), $production, 'id-501', PublicationKind::Page, 'c', $at);

        $subtree = $this->get(SubtreeSelector::class)->select(500, QueueAction::Remove, 'preview', $this->user(self::ADMIN));

        self::assertSame([500 => 0, 502 => 1, 504 => 2], self::sorted($subtree->pages(0)));
        self::assertSame([], $subtree->leftOut(0));
    }

    #[Test]
    public function subpagesInTheDefaultLanguage(): void
    {
        $selector = $this->get(SubtreeSelector::class);

        self::assertTrue($selector->hasSubpages(500));
        self::assertFalse($selector->hasSubpages(510));
        self::assertFalse($selector->hasSubpages(3));
    }

    #[Test]
    public function shortcutIsPublishedBeforeThePagesBelowIt(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['doktype' => 4, 'shortcut_mode' => 1], ['uid' => 511]);

        $subtree = $this->get(SubtreeSelector::class)->select(500, QueueAction::Publish, 'preview', $this->user(self::ADMIN));
        $pages = $subtree->pages(0);

        self::assertSame(1, $pages[511] ?? null, 'the shortcut is an entry');
        self::assertSame(2, $pages[512] ?? null, 'and so is the page below it');
        $order = array_keys($pages);
        self::assertLessThan(array_search(512, $order, true), array_search(511, $order, true));
        self::assertSame(['hiddenAncestor' => 2, 'hidden' => 1, 'pageType' => 1], $subtree->leftOut(0), 'the page below the shortcut is no longer left out');
    }
}
