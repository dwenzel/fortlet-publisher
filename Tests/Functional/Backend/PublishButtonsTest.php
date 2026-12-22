<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Backend;

use Dwenzel\FortletPublisher\Backend\PublishButtons;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\FileUsage;
use Dwenzel\FortletPublisher\EventListener\AddPublishButtons;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDown\DropDownDivider;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDown\DropDownItem;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDownButton;
use TYPO3\CMS\Backend\Template\Components\Buttons\LinkButton;
use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PublishButtonsTest extends FunctionalTestCase
{
    private const ADMIN = 1;
    private const EDITOR = 2;
    private const EDITOR_WITHOUT_PERMISSION = 3;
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
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')
            ->update('pages', ['tstamp' => self::PUBLISHED_AT - 100], ['deleted' => 0]);
    }

    /**
     * @param array<mixed> $edit
     */
    private static function editForm(array $edit): ServerRequestInterface
    {
        $request = (new ServerRequest('https://example.com/typo3/record/edit', 'GET', null, [], ['HTTP_HOST' => 'example.com', 'HTTPS' => 'on']))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/record/edit', ['_identifier' => 'record_edit']))
            ->withQueryParams(['edit' => $edit]);

        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }

    private function module(string $identifier, int $id): ServerRequestInterface
    {
        $module = $this->get(ModuleProvider::class)->getModule($identifier);
        self::assertNotNull($module, 'Module ' . $identifier . ' is registered');

        return (new ServerRequest('https://example.com/typo3/module'))
            ->withAttribute('module', $module)
            ->withQueryParams(['id' => (string)$id]);
    }

    private function published(int $uid, string $target, FileUsage $files = new FileUsage()): void
    {
        $registered = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get($target);
        self::assertInstanceOf(Target::class, $registered);
        $this->get(PublicationRepository::class)->recordSuccess(
            new RecordReference('pages', $uid),
            $registered,
            'id-' . $uid,
            PublicationKind::Page,
            'checksum',
            new \DateTimeImmutable('@' . self::PUBLISHED_AT),
            $files,
        );
    }

    /**
     * @return array<string, list<array{label: string, action: string, target: string, page: string}>> entries per button label
     */
    private function buttonsFor(int $user, int $pageUid): array
    {
        $backendUser = $this->setUpBackendUser($user);
        $language = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $buttons = $this->get(PublishButtons::class)->buttons(
            $pageUid,
            $backendUser,
            $language,
        );

        return self::describe($buttons);
    }

    /**
     * @param array<mixed> $buttons
     * @return array<string, list<array{label: string, action: string, target: string, page: string}>>
     */
    private static function describe(array $buttons): array
    {
        $result = [];
        foreach ($buttons as $button) {
            self::assertInstanceOf(DropDownButton::class, $button);
            $entries = [];
            foreach ($button->getItems() as $item) {
                if ($item instanceof DropDownDivider) {
                    $entries[] = ['label' => '---', 'action' => '', 'target' => '', 'page' => ''];
                    continue;
                }
                self::assertInstanceOf(DropDownItem::class, $item);
                $attributes = $item->getAttributes();
                $entries[] = [
                    'label' => (string)$item->getLabel(),
                    'action' => isset($attributes['data-fortlet-queue'])
                        ? 'queue:' . $attributes['data-fortlet-queue']
                        : (string)($attributes['data-fortlet-action'] ?? ''),
                    'target' => (string)($attributes['data-fortlet-target'] ?? ''),
                    'page' => (string)($attributes['data-fortlet-page'] ?? ''),
                ];
            }
            $result[$button->getLabel()] = $entries;
        }

        return $result;
    }

    /**
     * @param array<string, list<array{label: string, action: string, target: string, page: string}>> $buttons
     * @return array<string, list<string>>
     */
    private static function labels(array $buttons): array
    {
        return array_map(static fn(array $entries): array => array_column($entries, 'label'), $buttons);
    }

    #[Test]
    public function editFormOfOnePageNamesThatPage(): void
    {
        $buttons = $this->get(PublishButtons::class);

        self::assertSame(3, $buttons->pageUid(self::editForm(['pages' => [3 => 'edit']])));
    }

    #[Test]
    public function editFormsWithoutButtons(): void
    {
        $buttons = $this->get(PublishButtons::class);

        self::assertNull($buttons->pageUid(self::editForm(['pages' => [2 => 'edit', 3 => 'edit']])), 'two pages');
        self::assertNull($buttons->pageUid(self::editForm(['tt_content' => [3 => 'edit']])), 'content element');
        self::assertNull($buttons->pageUid(self::editForm(['pages' => [3 => 'new']])), 'new record');
        self::assertNull($buttons->pageUid(self::editForm(['pages' => [3 => 'edit'], 'tt_content' => [1 => 'edit']])), 'mixed tables');
        self::assertNull($buttons->pageUid(self::editForm(['pages' => [99 => 'edit']])), 'missing page');
    }

    #[Test]
    public function editFormOfATranslationNamesTheTranslation(): void
    {
        self::assertSame(7, $this->get(PublishButtons::class)->pageUid(self::editForm(['pages' => [7 => 'edit']])));
    }

    #[Test]
    public function pageModuleAndListModuleNameTheSelectedPage(): void
    {
        $buttons = $this->get(PublishButtons::class);

        self::assertSame(3, $buttons->pageUid($this->module('web_layout', 3)));
        self::assertSame(3, $buttons->pageUid($this->module('web_list', 3)));
    }

    #[Test]
    public function otherModulesAndMissingPagesGetNoButtons(): void
    {
        $buttons = $this->get(PublishButtons::class);

        self::assertNull($buttons->pageUid($this->module('site_configuration', 3)), 'other module');
        self::assertNull($buttons->pageUid($this->module('web_layout', 0)), 'no page selected');
        self::assertNull($buttons->pageUid($this->module('web_layout', 7)), 'translation');
        self::assertNull($buttons->pageUid(new ServerRequest('https://example.com/typo3/')), 'neither route nor module');
    }

    #[Test]
    public function adminGetsOneEntryPerTargetWithItsState(): void
    {
        $this->published(3, 'preview');

        $buttons = $this->buttonsFor(self::ADMIN, 3);

        self::assertSame([
            'Publish' => ['Preview (published)', 'Production (not published)'],
            'Unpublish' => ['Preview'],
        ], self::labels($buttons));
        self::assertSame(
            ['label' => 'Production (not published)', 'action' => 'publish', 'target' => 'production', 'page' => '3'],
            $buttons['Publish'][1],
        );
        self::assertSame(
            ['label' => 'Preview', 'action' => 'remove', 'target' => 'preview', 'page' => '3'],
            $buttons['Unpublish'][0],
        );
    }

    #[Test]
    public function fileChangedSincePublication(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_file')->insert('sys_file', [
            'uid' => 1,
            'storage' => 1,
            'identifier' => '/team.jpg',
            'name' => 'team.jpg',
            'tstamp' => self::PUBLISHED_AT + 60,
        ]);
        $this->published(3, 'preview', new FileUsage([1]));

        self::assertSame(
            ['Preview (edited since publication)', 'Production (not published)'],
            self::labels($this->buttonsFor(self::ADMIN, 3))['Publish'],
        );
    }

    #[Test]
    public function editedSincePublication(): void
    {
        $this->published(3, 'preview');
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')
            ->update('pages', ['tstamp' => self::PUBLISHED_AT + 60], ['uid' => 3]);

        self::assertSame(
            ['Preview (edited since publication)', 'Production (not published)'],
            self::labels($this->buttonsFor(self::ADMIN, 3))['Publish'],
        );
    }

    #[Test]
    public function editorSeesOnlyPermittedTargets(): void
    {
        $this->published(3, 'production');

        self::assertSame(['Publish' => ['Preview (not published)']], self::labels($this->buttonsFor(self::EDITOR, 3)));
    }

    #[Test]
    public function pageBeforeItsStartTimeCanBePublishedAndItsWaitEnded(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/time-windows.csv');
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@1776254400')));

        self::assertSame(
            ['Publish' => ['Preview (not published)', 'Production (not published)']],
            self::labels($this->buttonsFor(self::ADMIN, 300)),
        );
        self::assertSame([], $this->buttonsFor(self::ADMIN, 301), 'ended, never published');

        $preview = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get('preview');
        self::assertInstanceOf(Target::class, $preview);
        $this->get(PublicationRepository::class)->recordWait(
            new RecordReference('pages', 300),
            $preview,
            'id-300',
            PublicationKind::Page,
            new \DateTimeImmutable('@1776672000'),
        );
        $labels = self::labels($this->buttonsFor(self::ADMIN, 300));

        self::assertStringStartsWith('Preview (not published, will be published on ', $labels['Publish'][0] ?? '');
        self::assertSame(['Preview'], $labels['Unpublish'] ?? null);
    }

    #[Test]
    public function pageWithSubpagesOffersQueueingWithSubpages(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/subtree.csv');
        $this->published(504, 'preview');

        $buttons = $this->buttonsFor(self::ADMIN, 500);

        self::assertSame([
            'Publish' => [
                'Preview (not published)', 'Production (not published)', '---',
                'Preview with subpages…', 'Production with subpages…',
            ],
            'Unpublish' => ['Preview with subpages…'],
        ], self::labels($buttons));
        self::assertSame(
            ['label' => 'Preview with subpages…', 'action' => 'queue:publish', 'target' => 'preview', 'page' => '500'],
            $buttons['Publish'][3],
        );
        self::assertSame('queue:remove', $buttons['Unpublish'][0]['action']);
    }

    #[Test]
    public function publishedPageWithSubpagesOnTheTarget(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/subtree.csv');
        $this->published(500, 'preview');

        self::assertSame(['Preview', '---', 'Preview with subpages…'], self::labels($this->buttonsFor(self::ADMIN, 500))['Unpublish'] ?? null);
    }

    #[Test]
    public function hiddenPageCanOnlyBeUnpublished(): void
    {
        $this->published(5, 'preview');

        self::assertSame(['Unpublish' => ['Preview']], self::labels($this->buttonsFor(self::ADMIN, 5)));
    }

    #[Test]
    public function viewsWithoutButtons(): void
    {
        self::assertSame([], $this->buttonsFor(self::ADMIN, 4), 'folder');
        self::assertSame([], $this->buttonsFor(self::ADMIN, 21), 'site without targets');
        self::assertSame([], $this->buttonsFor(self::EDITOR_WITHOUT_PERMISSION, 3), 'editor without permission');
    }

    /**
     * The event takes the request as third argument from TYPO3 14 on.
     *
     * @param array<mixed> $buttons
     */
    private static function event(array $buttons, ServerRequestInterface $request): ModifyButtonBarEvent
    {
        $arguments = [$buttons, GeneralUtility::makeInstance(ButtonBar::class)];
        $class = new \ReflectionClass(ModifyButtonBarEvent::class);
        if (($class->getConstructor()?->getNumberOfParameters() ?? 0) > 2) {
            $arguments[] = $request;
        }

        return $class->newInstanceArgs($arguments);
    }

    #[Test]
    public function listenerAddsTheButtonsAsOwnGroup(): void
    {
        $this->setUpBackendUser(self::ADMIN);
        $request = self::editForm(['pages' => [3 => 'edit']]);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $event = self::event([ButtonBar::BUTTON_POSITION_LEFT => [1 => [GeneralUtility::makeInstance(LinkButton::class)]]], $request);

        $this->get(AddPublishButtons::class)($event);

        $left = $event->getButtons()[ButtonBar::BUTTON_POSITION_LEFT];
        self::assertSame([1, 90], array_keys($left));
        self::assertSame(['Publish'], array_keys(self::describe($left[90])));
    }

    #[Test]
    public function listenerLeavesOtherViewsAlone(): void
    {
        $this->setUpBackendUser(self::ADMIN);
        $request = self::editForm(['tt_content' => [1 => 'edit']]);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $event = self::event([], $request);

        $this->get(AddPublishButtons::class)($event);

        self::assertSame([], $event->getButtons());
    }
}
