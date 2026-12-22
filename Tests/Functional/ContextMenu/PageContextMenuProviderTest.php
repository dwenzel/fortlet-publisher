<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\ContextMenu;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\ContextMenu\PageContextMenuProvider;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\PageTranslations;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Queue\SubtreeSelector;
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
            $this->get(SubtreeSelector::class),
            $this->get(PageTranslations::class),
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
            [
                'fortletPublish_preview', 'fortletPublishTree_preview', 'fortletRemove_preview',
                'fortletPublish_production', 'fortletPublishTree_production', 'fortletRemove_production',
            ],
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

    #[Test]
    public function pageWithSubpagesOffersEntriesWithSubpages(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/subtree.csv');

        $children = $this->children($this->provider(self::EDITOR, 'pages', 500));

        self::assertSame(['fortletPublish_preview', 'fortletPublishTree_preview', 'fortletRemove_preview'], array_keys($children));
        self::assertSame('Publish with subpages to Preview', $children['fortletPublishTree_preview']['label']);
        self::assertSame('publishTree', $children['fortletPublishTree_preview']['callbackAction']);
        self::assertSame('publish', self::attribute($children['fortletPublishTree_preview'], 'data-action'));
        self::assertSame('preview', self::attribute($children['fortletPublishTree_preview'], 'data-target'));
    }

    #[Test]
    public function removalWithSubpagesWhenAPageBelowIsOnTheTarget(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/subtree.csv');
        $preview = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get('preview');
        self::assertNotNull($preview);
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('pages', 504), $preview, 'id-504', PublicationKind::Page, 'c', new \DateTimeImmutable('@1797000000'));

        $children = $this->children($this->provider(self::EDITOR, 'pages', 500));

        self::assertSame('Remove with subpages from Preview', $children['fortletRemoveTree_preview']['label'] ?? null);
        self::assertSame('remove', self::attribute($children['fortletRemoveTree_preview'], 'data-action'));
    }

    #[Test]
    public function pageWithoutSubpagesOffersNoEntriesWithSubpages(): void
    {
        $children = $this->children($this->provider(self::EDITOR, 'pages', 3));

        self::assertArrayNotHasKey('fortletPublishTree_preview', $children);
    }

    #[Test]
    public function pageWithTranslationsOffersPublishingThemToTargetsOfTheirLanguages(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/translations.csv');

        $children = $this->children($this->provider(self::ADMIN, 'pages', 902));

        self::assertArrayHasKey('fortletPublishTranslations_preview', $children);
        $attributes = $children['fortletPublishTranslations_preview']['additionalAttributes'] ?? null;
        self::assertIsArray($attributes);
        self::assertSame('publishWithTranslations', $attributes['data-action'] ?? null);
        self::assertArrayNotHasKey('fortletPublishTranslations_german', $children);
    }

    #[Test]
    public function translationGetsEntriesForTargetsOfItsLanguageOnly(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/translations.csv');

        $children = $this->children($this->provider(self::ADMIN, 'pages', 9021));

        self::assertArrayHasKey('fortletPublish_preview', $children);
        self::assertArrayNotHasKey('fortletPublish_german', $children);
        self::assertArrayNotHasKey('fortletPublishTranslations_preview', $children);
    }
}
