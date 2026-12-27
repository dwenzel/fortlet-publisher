<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Controller;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Controller\PublishModuleController;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PublishModuleControllerTest extends FunctionalTestCase
{
    private const ADMIN = 1;
    private const EDITOR = 2;
    private const NO_TARGET = 3;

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
            ->update('pages', ['tstamp' => 1797000000 - 100], ['deleted' => 0]);
        // module access for the editors' group, and a group with the module but no target
        $groups = $this->get(ConnectionPool::class)->getConnectionForTable('be_groups');
        $groups->update('be_groups', ['groupMods' => 'web,web_fortletpublisher'], ['uid' => 1]);
        $groups->insert('be_groups', ['uid' => 2, 'title' => 'Module only', 'groupMods' => 'web,web_fortletpublisher', 'db_mountpoints' => '1']);
        $this->get(ConnectionPool::class)->getConnectionForTable('be_users')->update('be_users', ['usergroup' => '2'], ['uid' => self::NO_TARGET]);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function render(int $user, array $query): string
    {
        $backendUser = $this->setUpBackendUser($user);
        $GLOBALS['LANG'] = $this->get(\TYPO3\CMS\Core\Localization\LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $module = $this->get(ModuleProvider::class)->getModule(PublishModuleController::MODULE, $backendUser);
        self::assertNotNull($module, 'the module is registered and the user may access it');
        $request = (new ServerRequest('https://www.example.org/typo3/module/web/fortlet-publisher', 'GET'))
            ->withQueryParams($query)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('module', $module)
            ->withAttribute('route', new Route('/module/web/fortlet-publisher', ['packageName' => 'dwenzel/fortlet-publisher', 'module' => $module]))
            ->withAttribute('moduleData', ModuleData::createFromModule($module, []));
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return (string)$this->get(PublishModuleController::class)->handleRequest($request)->getBody();
    }

    #[Test]
    public function moduleIsCalledPublishAndUsesThePageTree(): void
    {
        $module = $this->get(ModuleProvider::class)->getModule(PublishModuleController::MODULE);

        self::assertNotNull($module);
        self::assertSame('@typo3/backend/tree/page-tree-element', $module->getNavigationComponent());
        self::assertSame('LLL:EXT:fortlet_publisher/Resources/Private/Language/locallang_mod.xlf:mlang_tabs_tab', $module->getTitle());
    }

    #[Test]
    public function withoutAPageTheModuleAsksForOne(): void
    {
        self::assertStringContainsString('Select a page in the page tree.', $this->render(self::ADMIN, []));
    }

    #[Test]
    public function listShowsPagesStatesAndCountsPerTarget(): void
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get('preview');
        self::assertNotNull($target);
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('pages', 501), $target, 'id-501', PublicationKind::Page, 'checksum', new \DateTimeImmutable('@1797000000'));

        $html = $this->render(self::ADMIN, ['id' => 500, 'depth' => '1']);

        self::assertStringContainsString('<h1>Services</h1>', $html);
        self::assertStringContainsString('>Offer</a>', $html);
        self::assertStringContainsString('>Archive</a>', $html);
        self::assertStringNotContainsString('>Downloads</a>', $html, 'folders are not listed');
        self::assertStringContainsString('<th>Preview</th>', $html);
        self::assertStringContainsString('<th>Production</th>', $html);
        self::assertStringContainsString('badge-success">published</span>', $html);
        self::assertStringContainsString('published: <strong>1</strong>', $html);
        self::assertStringContainsString('data-fortlet-module-action="publish" data-page="500" data-target="preview" data-depth="1"', $html);
        self::assertStringNotContainsString('data-fortlet-module-action="listed"', $html, 'no filter, no "publish the listed pages"');
    }

    #[Test]
    public function filterOffersToPublishTheListedPages(): void
    {
        $html = $this->render(self::ADMIN, ['id' => 500, 'depth' => '0', 'filter' => '1', 'target' => 'preview', 'states' => ['notPublished']]);

        self::assertStringContainsString('data-fortlet-module-action="listed" data-page="500" data-target="preview" data-depth="0" data-language="0" data-states="notPublished"', $html);
        self::assertStringContainsString('>Deeper</a>', $html);
    }

    #[Test]
    public function editorSeesOnlyTargetsItMayPublishTo(): void
    {
        $html = $this->render(self::EDITOR, ['id' => 500]);

        self::assertStringContainsString('<th>Preview</th>', $html);
        self::assertStringNotContainsString('<th>Production</th>', $html);
        self::assertStringNotContainsString('>Restricted</a>', $html, 'pages the editor may not show are not listed');
    }

    #[Test]
    public function userWithoutTargetIsTold(): void
    {
        self::assertStringContainsString('has no Fortlet target you may publish to', $this->render(self::NO_TARGET, ['id' => 500]));
    }
}
