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
use TYPO3\CMS\Backend\Utility\BackendUtility;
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
    public function titlesAreTextAndTheIconOpensTheContextMenu(): void
    {
        $html = $this->render(self::ADMIN, ['id' => 500]);

        self::assertDoesNotMatchRegularExpression('#href="[^"]*typo3/(record|main)#', html_entity_decode($html), 'no link to the edit form or the backend');
        $rows = self::rowsOf($html);
        self::assertMatchesRegularExpression('#<button type="button" class="btn btn-link"[^>]*data-contextmenu-trigger="click"[^>]*data-contextmenu-table="pages"[^>]*data-contextmenu-uid="501"#', $rows[501]);
        self::assertMatchesRegularExpression('#</button> Offer\s*</div>#', $rows[501], 'the title as text after the icon');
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
        $rows = self::rowsOf($html);
        self::assertSame([500, 501, 502, 513], array_keys($rows), 'the folder has nothing listed below it at this depth');
        self::assertSame(1, substr_count($html, '<th>Status</th>'), 'one state column, for the filter\'s target (the first one)');
        self::assertSame(1, substr_count($html, '<th>Published</th>'));
        self::assertStringContainsString('<h2 class="card-title h4 mb-0">Production</h2>', $html, 'the counts stay per target');
        self::assertStringContainsString('<span class="text-success me-1" title="published">', $rows[501]);
        self::assertStringContainsString('<span class="visually-hidden">published</span>', $rows[501]);
        self::assertStringContainsString('<td class="nowrap">' . BackendUtility::datetime(1797000000) . '</td>', $rows[501], 'the time of publication in its own column');
        self::assertStringContainsString('<span class="text-body-secondary me-1" title="not published">', $rows[502]);
        self::assertStringContainsString('published: <strong>1</strong>', $html);
        self::assertStringContainsString('data-fortlet-module-action="publish" data-page="500" data-target="preview" data-depth="1"', $html);
        self::assertStringNotContainsString('data-fortlet-module-action="listed"', $html, 'no filter, no "publish the listed pages"');
    }

    #[Test]
    public function filterOffersToPublishTheListedPages(): void
    {
        $html = $this->render(self::ADMIN, ['id' => 500, 'depth' => '0', 'filter' => '1', 'target' => 'preview', 'states' => ['notPublished']]);

        self::assertStringContainsString('data-fortlet-module-action="listed" data-page="500" data-target="preview" data-depth="0" data-language="0" data-states="notPublished"', $html);
        self::assertArrayHasKey(510, self::rowsOf($html));
        self::assertStringContainsString('Publish the listed pages (13)', $html);
    }


    #[Test]
    public function uncheckingPublishedHidesPublishedPages(): void
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get('preview');
        self::assertNotNull($target);
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('pages', 501), $target, 'id-501', PublicationKind::Page, 'checksum', new \DateTimeImmutable('@1797000000'));
        $allButPublished = ['notPublished', 'edited', 'failed', 'queued', 'waiting'];

        $html = $this->render(self::ADMIN, ['id' => 500, 'depth' => '1', 'filter' => '1', 'target' => 'preview', 'states' => $allButPublished]);

        self::assertArrayNotHasKey(501, self::rowsOf($html), 'page 501 is published on Preview');
        self::assertArrayHasKey(502, self::rowsOf($html));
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
        $listedRows = count(array_filter(self::rowsOf($html), static fn(string $row): bool => str_starts_with($row, '<tr data-uid="') && str_contains($row, 'data-fortlet-module-row="page"')));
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


    /**
     * @return array<int, string> the markup of each row, by page uid
     */
    private static function rowsOf(string $html): array
    {
        preg_match_all('#<tr data-uid="(\d+)" data-fortlet-module-row="\w+".*?</tr>#s', $html, $matches, PREG_SET_ORDER);
        $rows = [];
        foreach ($matches as $match) {
            $rows[(int)$match[1]] = $match[0];
        }

        return $rows;
    }

    #[Test]
    public function rowsShowTheCorePageIconWithItsTextAndTreeLines(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['endtime' => 1893456000], ['uid' => 502]);

        $rows = self::rowsOf($this->render(self::ADMIN, ['id' => 500, 'depth' => '0']));

        self::assertMatchesRegularExpression('#<span title="id=502 - Archive - Hidden - [^"]*2030-01-01[^"]*" aria-label="id=502 - Archive - Hidden - [^"]*" role="img"><span class="t3js-icon[^"]*" data-identifier="apps-pagetree-page-default"#', $rows[502], 'hidden and the end time are readable as text');
        self::assertStringContainsString('overlay-hidden', $rows[502], 'the core icon has the hidden overlay');
        self::assertStringNotContainsString('badge-default">hidden<', $rows[502], 'no separate badge');
        self::assertStringNotContainsString('treeline-icon', $rows[500], 'the selected page is the root of the tree');
        self::assertStringContainsString('<span class="treeline-icon treeline-icon-join"></span>', $rows[501]);
        self::assertStringContainsString('<span class="treeline-icon treeline-icon-line"></span><span class="treeline-icon treeline-icon-joinbottom"></span>', $rows[504]);
        self::assertStringContainsString('<span class="treeline-icon treeline-icon-clear"></span><span class="treeline-icon treeline-icon-joinbottom"></span>', $rows[514]);
    }

    #[Test]
    public function foldersAndPagesAboveFilteredPagesAreDimmedWithoutActions(): void
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get('preview');
        self::assertNotNull($target);
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('pages', 500), $target, 'id-500', PublicationKind::Page, 'checksum', new \DateTimeImmutable('@1797000000'));

        $rows = self::rowsOf($this->render(self::ADMIN, ['id' => 500, 'depth' => '0', 'filter' => '1', 'target' => 'preview', 'states' => ['notPublished']]));

        self::assertStringStartsWith('<tr data-uid="500" data-fortlet-module-row="context" class="opacity-50">', $rows[500], 'published, shown for context');
        self::assertStringStartsWith('<tr data-uid="503" data-fortlet-module-row="structure" class="opacity-50">', $rows[503], 'the folder');
        self::assertStringStartsWith('<tr data-uid="508" data-fortlet-module-row="page">', $rows[508]);
        self::assertStringNotContainsString('data-fortlet-page-action', $rows[500]);
        self::assertStringNotContainsString('data-fortlet-page-action', $rows[503]);
        self::assertStringNotContainsString('badge', $rows[503], 'no states for the folder');
        self::assertStringContainsString('<span class="text-success me-1" title="published">', $rows[500], 'a context row shows its states');
    }

    #[Test]
    public function actionsPerPageFollowTheStateOnTheFiltersTarget(): void
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get('preview');
        self::assertNotNull($target);
        $publications = $this->get(PublicationRepository::class);
        foreach ([500, 501, 502, 504] as $uid) {
            $publications->recordSuccess(new RecordReference('pages', $uid), $target, 'id-' . $uid, PublicationKind::Page, 'checksum', new \DateTimeImmutable('@1797000000'));
        }
        // edited after its publication
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['tstamp' => 1797000100], ['uid' => 500]);
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['tstamp' => 1797000100], ['uid' => 502]);

        $rows = self::rowsOf($this->render(self::ADMIN, ['id' => 500, 'depth' => '1', 'target' => 'preview']));

        self::assertStringNotContainsString('data-fortlet-page-action="publish"', $rows[501], 'published: unpublish only');
        self::assertStringContainsString('data-fortlet-page-action="remove" data-page="501" data-target="preview" title="Unpublish from Preview" aria-label="Unpublish from Preview"', $rows[501]);
        self::assertStringContainsString('data-fortlet-page-action="publish" data-page="500" data-target="preview" title="Publish to Preview" aria-label="Publish to Preview"', $rows[500], 'edited: both');
        self::assertStringContainsString('data-fortlet-page-action="remove" data-page="500"', $rows[500]);
        self::assertStringContainsString('data-identifier="actions-cloud-slash"', $rows[500], 'unpublishing does not look like deleting');
        self::assertStringContainsString('<span class="text-warning me-1" title="edited since publication">', $rows[500]);
        self::assertMatchesRegularExpression('#<button type="button" class="btn btn-default opacity-50" aria-disabled="true" title="([^"]+)" aria-label="\1" data-fortlet-page-refused>#', $rows[502], 'hidden and edited: publish shown, deactivated, with the reason');
        self::assertStringNotContainsString('data-fortlet-page-action="publish" data-page="502"', $rows[502]);
        self::assertStringContainsString('data-fortlet-page-action="remove" data-page="502"', $rows[502], 'still on the target: unpublish stays');
        self::assertStringContainsString('data-fortlet-page-action="publish" data-page="513"', $rows[513], 'not published: publish only');
        self::assertStringNotContainsString('data-fortlet-page-action="remove"', $rows[513]);
        self::assertStringContainsString('data-confirm-title="Unpublish &quot;Offer&quot; from Preview?"', $rows[501]);
        self::assertStringContainsString('Its translations on Preview are removed with it.', $rows[501]);
        self::assertStringContainsString('data-confirm-blocked="Subpages of this page are still on Preview', $rows[501], 'its subpage 504 is on Preview');
        self::assertStringContainsString('data-confirm-blocked=""', $rows[502]);
        self::assertStringContainsString('title="Hidden pages are not published."', $rows[502]);
    }

    #[Test]
    public function aCutTreeSaysSoAndTheListedActionNamesAllPages(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        for ($uid = 600; $uid < 1650; $uid++) {
            $connection->insert('pages', ['uid' => $uid, 'pid' => 500, 'title' => 'Page ' . $uid, 'slug' => '/p' . $uid, 'doktype' => 1, 'sorting' => 2000 + $uid, 'perms_everybody' => 1]);
        }

        $html = $this->render(self::ADMIN, ['id' => 500, 'depth' => '1', 'filter' => '1', 'target' => 'preview', 'states' => ['notPublished']]);

        self::assertStringContainsString('Showing 1,000 of 1,054 pages. Choose fewer levels or a page further down to see the rest.', $html);
        self::assertStringContainsString('Publish the listed pages (1,054)', $html);
        self::assertCount(1000, self::rowsOf($html));
    }

    #[Test]
    public function editorSeesOnlyTargetsItMayPublishTo(): void
    {
        $html = $this->render(self::EDITOR, ['id' => 500]);

        self::assertStringContainsString('<th>Status</th>', $html);
        self::assertStringContainsString('<th>Published</th>', $html);
        self::assertStringNotContainsString('Production', $html);
        self::assertStringNotContainsString(' Restricted', implode('', self::rowsOf($html)), 'pages the editor may not show are not listed');
    }

    #[Test]
    public function userWithoutTargetIsTold(): void
    {
        self::assertStringContainsString('has no Fortlet target you may publish to', $this->render(self::NO_TARGET, ['id' => 500]));
    }
}
