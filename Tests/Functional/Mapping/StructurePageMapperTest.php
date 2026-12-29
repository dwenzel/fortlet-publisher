<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\ConfiguredPageMapper;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class StructurePageMapperTest extends FunctionalTestCase
{
    private const NAMESPACE = '3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10';
    private const NOW = 1776254400;

    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/ancestors.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/time-windows.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/shortcuts.csv');
        // 15 April 2026, 12:00 UTC
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . self::NOW)));
    }

    private function mapper(): PageMapper
    {
        return $this->get(PageMapper::class);
    }

    private function id(int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, 'pages', $uid);
    }

    #[Test]
    public function configuredMapperIsTheDefault(): void
    {
        self::assertInstanceOf(ConfiguredPageMapper::class, $this->mapper());
    }

    #[Test]
    public function rootPage(): void
    {
        $page = $this->mapper()->map(1);

        self::assertSame('main', $page->siteIdentifier);
        self::assertSame($this->id(1), $page->fortletId);
        self::assertSame('pages', $page->source->table);
        self::assertSame(1, $page->source->uid);
        self::assertSame([
            'id' => $this->id(1),
            'name' => 'Home',
            'slug' => '',
            'isRoot' => true,
            'locale' => 'en-US',
            'metadata' => ['title' => 'Home', 'description' => 'Welcome'],
        ], $page->document);
    }

    #[Test]
    public function subpage(): void
    {
        self::assertSame([
            'id' => $this->id(3),
            'name' => 'Team',
            'slug' => 'team',
            'parent' => $this->id(2),
            'metadata' => ['title' => 'Team', 'description' => 'Our people'],
        ], $this->mapper()->map(3)->document);
    }

    #[Test]
    public function documentHasNoTypeDataSlotsOrTypo3Fields(): void
    {
        $document = $this->mapper()->map(2)->document;

        self::assertSame(['id', 'name', 'slug', 'parent', 'metadata'], array_keys($document));
        self::assertSame(['title' => 'About'], $document['metadata']);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function notPublishable(): array
    {
        return [
            'folder' => [4, 'pageType'],
            'link page' => [338, 'pageType'],
            'shortcut to a deleted page' => [334, 'shortcutTargetMissing'],
            'shortcut to an unknown page' => [341, 'shortcutTargetMissing'],
            'shortcut to another site' => [335, 'shortcutToOtherSite'],
            'hidden shortcut' => [336, 'hidden'],
            'page below a hidden shortcut' => [337, 'hiddenAncestor'],
            'hidden page' => [5, 'hidden'],
            'slug with uppercase and umlaut' => [6, 'slug'],
            'translation without start page of its language' => [7, 'languageStartPageMissing'],
            'deleted page' => [8, 'pageNotFound'],
            'unknown page' => [99, 'pageNotFound'],
            'site without namespace' => [21, 'noNamespace'],
            'page outside a site' => [30, 'noSite'],
            'page below a hidden page' => [19, 'hiddenAncestor'],
            'page two levels below a hidden page' => [22, 'hiddenAncestor'],
            'page below a link page' => [339, 'ancestorType'],
            'page before its start time' => [300, 'startsLater'],
            'page after its end time' => [301, 'ended'],
            'page below an ended page' => [304, 'ancestorEnded'],
            'page below a page not yet started' => [306, 'ancestorStartsLater'],
        ];
    }

    #[Test]
    #[DataProvider('notPublishable')]
    public function pageIsNotPublishable(int $uid, string $reason): void
    {
        self::assertSame($reason === 'startsLater', $this->mapper()->isPublishable($uid), 'offered for publishing only to wait for its start time');
        try {
            $this->mapper()->map($uid);
            self::fail('NotPublishable expected');
        } catch (NotPublishable $e) {
            self::assertSame($reason, $e->reason);
            self::assertStringStartsWith(NotPublishable::LANGUAGE_FILE . ':notPublishable.', $e->labelKey());
        }
    }

    #[Test]
    public function publishablePage(): void
    {
        self::assertTrue($this->mapper()->isPublishable(1));
        self::assertTrue($this->mapper()->isPublishable(3));
        self::assertTrue($this->mapper()->isPublishable(10), 'page type added by the installation');
        self::assertTrue($this->mapper()->isPublishable(302), 'within its time window');
        self::assertTrue($this->mapper()->isPublishable(308), 'below an ended folder');
    }

    #[Test]
    public function hiddenPageBeforeItsStartTimeIsNotOffered(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['hidden' => 1], ['uid' => 300]);

        self::assertFalse($this->mapper()->isPublishable(300));
    }

    #[Test]
    public function reasonNamesTheTime(): void
    {
        $cases = [
            [300, [BackendUtility::datetime(1776672000)], 1776672000],
            [301, [BackendUtility::datetime(1762128000)], 1762128000],
            [304, ['Offer', BackendUtility::datetime(1762128000)], 1762128000],
            [306, ['Teaser', BackendUtility::datetime(1776672000)], 1776672000],
        ];
        foreach ($cases as [$uid, $arguments, $time]) {
            try {
                $this->mapper()->map($uid);
                self::fail('NotPublishable expected');
            } catch (NotPublishable $e) {
                self::assertSame($arguments, $e->arguments);
                self::assertSame($time, $e->time);
            }
        }
    }

    /**
     * @return array<string, array{int, int, string}>
     */
    public static function pagesBelowFoldersAndSpacers(): array
    {
        return [
            'below a hidden folder at the top' => [12, 1, 'campaign'],
            'below a folder in a folder' => [15, 2, 'offer'],
            'below a spacer' => [17, 1, 'below-spacer'],
        ];
    }

    #[Test]
    #[DataProvider('pagesBelowFoldersAndSpacers')]
    public function foldersAndSpacersAreSkippedForTheParent(int $uid, int $parent, string $slug): void
    {
        $document = $this->mapper()->map($uid)->document;

        self::assertSame($this->id($parent), $document['parent']);
        self::assertSame($slug, $document['slug']);
        self::assertTrue($this->mapper()->isPublishable($uid));
    }

    #[Test]
    public function reasonNamesThePageAbove(): void
    {
        foreach ([[22, 'hiddenAncestor', 'Secret'], [339, 'ancestorType', 'Partner link']] as [$uid, $reason, $title]) {
            try {
                $this->mapper()->map($uid);
                self::fail('NotPublishable expected');
            } catch (NotPublishable $e) {
                self::assertSame($reason, $e->reason);
                self::assertSame([$title], $e->arguments);
            }
        }
    }

    #[Test]
    public function shortcutIsSentAsARedirectPage(): void
    {
        self::assertTrue($this->mapper()->isPublishable(330));
        $document = $this->mapper()->map(330)->document;

        self::assertSame(['id', 'name', 'slug', 'parent', 'metadata', 'redirect'], array_keys($document));
        self::assertSame('press', $document['slug']);
        self::assertSame($this->id(1), $document['parent']);
        self::assertSame(['page' => $this->id(3)], $document['redirect']);
    }

    /**
     * @return array<string, array{int, array<string, mixed>}>
     */
    public static function shortcutModes(): array
    {
        return [
            'selected page' => [330, ['page' => 3]],
            'selected page that is a shortcut' => [333, ['page' => 330]],
            'parent page' => [332, ['page' => 2]],
            'first subpage' => [340, ['firstChild' => true]],
            'random subpage' => [331, ['firstChild' => true]],
            'no page selected' => [9, ['firstChild' => true]],
        ];
    }

    /**
     * @param array<string, mixed> $expected with uids in place of Fortlet ids
     */
    #[Test]
    #[DataProvider('shortcutModes')]
    public function redirectFollowsTheShortcutMode(int $uid, array $expected): void
    {
        if (isset($expected['page']) && is_int($expected['page'])) {
            $expected['page'] = $this->id($expected['page']);
        }

        self::assertSame($expected, $this->mapper()->map($uid)->document['redirect']);
    }

    #[Test]
    public function pageBelowAShortcutHasTheShortcutAsParent(): void
    {
        self::assertTrue($this->mapper()->isPublishable(18));
        $document = $this->mapper()->map(18)->document;

        self::assertSame($this->id(9), $document['parent']);
        self::assertSame('job-offer', $document['slug']);
        self::assertArrayNotHasKey('redirect', $document);
    }
}
