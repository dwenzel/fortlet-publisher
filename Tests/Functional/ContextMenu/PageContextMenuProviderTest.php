<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\ContextMenu;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\ContextMenu\PageContextMenuProvider;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Shared\SharedOffer;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageContextMenuProviderTest extends FunctionalTestCase
{
    private const ADMIN = 1;
    private const EDITOR = 2;
    private const EDITOR_WITHOUT_PERMISSION = 3;

    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/shared.csv');
    }

    private function provider(int $user, string $table, int $uid): PageContextMenuProvider
    {
        $backendUser = $this->setUpBackendUser($user);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $provider = new PageContextMenuProvider(
            $this->get(SiteFinder::class),
            $this->get(TargetRegistry::class),
            $this->get(PublishPermission::class),
            $this->get(PageMapper::class),
            new SharedOffer($this->get(SiteFinder::class), $this->get(MappingRegistry::class)),
        );
        $provider->setContext($table, (string)$uid, 'tree');

        return $provider;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function children(PageContextMenuProvider $provider): array
    {
        self::assertTrue($provider->canHandle());
        $items = $provider->addItems([]);
        $submenu = $items['fortlet'] ?? null;
        self::assertIsArray($submenu);
        self::assertSame('submenu', $submenu['type'] ?? null);
        self::assertIsArray($submenu['childItems']);
        /** @var array<string, array<string, mixed>> $children */
        $children = $submenu['childItems'];

        return $children;
    }

    #[Test]
    public function editorGetsEntriesForPermittedTargetsOnly(): void
    {
        $children = $this->children($this->provider(self::EDITOR, 'pages', 3));

        self::assertSame(['fortletPublish_preview', 'fortletRemove_preview'], array_keys($children));
        self::assertSame('Publish to Preview', $children['fortletPublish_preview']['label']);
        self::assertSame('Remove from Preview', $children['fortletRemove_preview']['label']);
        self::assertSame([
            'data-callback-module' => PageContextMenuProvider::MODULE,
            'data-target' => 'preview',
            'data-action' => 'publish',
        ], $children['fortletPublish_preview']['additionalAttributes']);
        self::assertSame('publishPage', $children['fortletPublish_preview']['callbackAction']);
        self::assertSame('remove', self::attribute($children['fortletRemove_preview'], 'data-action'));
    }

    #[Test]
    public function adminGetsEntriesForAllTargets(): void
    {
        $children = $this->children($this->provider(self::ADMIN, 'pages', 1));

        self::assertSame(
            ['fortletPublish_preview', 'fortletRemove_preview', 'fortletPublish_production', 'fortletRemove_production'],
            array_keys($children),
        );
    }

    #[Test]
    public function folderGetsNoPublishEntry(): void
    {
        $children = $this->children($this->provider(self::EDITOR, 'pages', 4));

        self::assertSame(['fortletRemove_preview'], array_keys($children));
    }

    #[Test]
    public function siteWithoutTargetsGetsNoEntries(): void
    {
        self::assertFalse($this->provider(self::ADMIN, 'pages', 21)->canHandle());
        self::assertFalse($this->provider(self::ADMIN, 'pages', 30)->canHandle());
    }

    #[Test]
    public function editorWithoutPermissionGetsNoEntries(): void
    {
        self::assertFalse($this->provider(self::EDITOR_WITHOUT_PERMISSION, 'pages', 3)->canHandle());
    }

    #[Test]
    public function otherTablesAreNotHandled(): void
    {
        self::assertFalse($this->provider(self::ADMIN, 'tt_content', 3)->canHandle());
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function attribute(array $item, string $name): mixed
    {
        self::assertIsArray($item['additionalAttributes']);

        return $item['additionalAttributes'][$name] ?? null;
    }

    #[Test]
    public function siteRootPageWithSharedDocumentsOffersPublishingThem(): void
    {
        $children = $this->children($this->provider(1, 'pages', 95));

        self::assertArrayHasKey('fortletShared_preview', $children);
        self::assertSame('publishShared', $children['fortletShared_preview']['callbackAction'] ?? null);
        self::assertArrayNotHasKey('fortletShared_preview', $this->children($this->provider(1, 'pages', 1)), 'its site lists no shared documents');
    }
}
