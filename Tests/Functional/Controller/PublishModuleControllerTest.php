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
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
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

    /**
     * A GET form drops the query of its action; the browser builds the query from the fields.
     * Without the route token TYPO3 sends the request to the login route, which forwards a
     * logged-in user to the whole backend, and that then loads inside the module's frame.
     */
    #[Test]
    public function filterFormSubmitsToTheModuleRouteWithAValidToken(): void
    {
        $html = $this->render(self::ADMIN, ['id' => 500]);

        $document = new \DOMDocument();
        self::assertTrue(@$document->loadHTML($html));
        $forms = (new \DOMXPath($document))->query('//form[contains(@class, "fortlet-module-filter")]');
        self::assertNotFalse($forms);
        $form = $forms->item(0);
        self::assertInstanceOf(\DOMElement::class, $form);
        $action = $form->getAttribute('action');
        self::assertSame('typo3/module/web/fortlet-publisher', ltrim((string)parse_url($action, PHP_URL_PATH), '/'), 'the module route, not the backend\'s main entry');
        $method = strtolower($form->getAttribute('method'));
        $fields = [];
        $inputs = (new \DOMXPath($document))->query('.//input[@type="hidden"]', $form);
        self::assertNotFalse($inputs);
        foreach ($inputs as $input) {
            self::assertInstanceOf(\DOMElement::class, $input);
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        if ($method === 'get') {
            // what the browser sends: only the fields, never the action's own query
            $sent = $fields;
        } else {
            parse_str((string)parse_url($action, PHP_URL_QUERY), $sent);
            $sent += $fields;
        }

        self::assertIsString($sent['token'] ?? null, 'the request carries the route token');
        self::assertTrue(
            $this->get(FormProtectionFactory::class)->createForType('backend')->validateToken($sent['token'], 'route', PublishModuleController::MODULE),
            'the token is valid for the module route',
        );
        self::assertSame('500', $sent['id'] ?? null);
    }

    #[Test]
    public function pagingAndEditLinksCarryTheirRouteToken(): void
    {
        $html = $this->render(self::ADMIN, ['id' => 500]);

        preg_match_all('#href="(/?typo3/(?:module|record)/[^"]*)"#', html_entity_decode($html), $links);
        self::assertNotSame([], $links[1]);
        foreach ($links[1] as $link) {
            self::assertStringNotContainsString('/typo3/main', $link);
            self::assertStringContainsString('token=', $link, $link);
        }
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
    public function uncheckingPublishedHidesPublishedPages(): void
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get('preview');
        self::assertNotNull($target);
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('pages', 501), $target, 'id-501', PublicationKind::Page, 'checksum', new \DateTimeImmutable('@1797000000'));
        $allButPublished = ['notPublished', 'edited', 'failed', 'queued', 'waiting'];

        $html = $this->render(self::ADMIN, ['id' => 500, 'depth' => '1', 'filter' => '1', 'target' => 'preview', 'states' => $allButPublished]);

        self::assertStringNotContainsString('>Offer</a>', $html, 'page 501 is published on Preview');
        self::assertStringContainsString('>Archive</a>', $html);
        self::assertStringNotContainsString('value="published" id="fortlet-module-state-published" checked', $html);
        self::assertStringContainsString('value="edited" id="fortlet-module-state-edited" checked', $html);
        self::assertStringContainsString('published: <strong>1</strong>', $html, 'the counts stay those of all pages');
        self::assertStringContainsString('data-fortlet-module-action="listed" data-page="500" data-target="preview" data-depth="1" data-language="0" data-states="' . implode(',', $allButPublished) . '"', $html);

        $this->setUpBackendUser(self::ADMIN);
        $response = $this->get(\Dwenzel\FortletPublisher\Controller\QueueController::class)->handle(
            (new ServerRequest('https://www.example.org/typo3/ajax/fortlet-publisher/queue', 'POST'))
                ->withParsedBody(['action' => 'countListed', 'page' => 500, 'target' => 'preview', 'depth' => '1', 'language' => '0', 'states' => implode(',', $allButPublished)]),
        );
        $json = json_decode((string)$response->getBody(), true);
        self::assertIsArray($json);
        self::assertIsArray($json['depths']);
        self::assertIsArray($json['depths'][0]);
        preg_match_all('#>([^<>]+)</a>#', $html, $titles);
        $listedRows = count(array_filter($titles[1], static fn(string $title): bool => !in_array($title, ['Previous', 'Next', 'Deeper'], true)));
        self::assertStringContainsString((string)$listedRows, (string)json_encode($json['labels'] ?? null), '"publish the listed pages" counts the rows the list shows');
    }

    #[Test]
    public function withoutAChoiceAllStatesOfTheFirstTargetAreShown(): void
    {
        $html = $this->render(self::ADMIN, ['id' => 500]);

        foreach (['notPublished', 'published', 'edited', 'failed', 'queued', 'waiting'] as $state) {
            self::assertStringContainsString('value="' . $state . '" id="fortlet-module-state-' . $state . '" checked', $html);
        }
        self::assertStringNotContainsString('No filter', $html, 'the filter always has a target');
        self::assertMatchesRegularExpression('#<option value="preview"\s+selected#', $html);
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
