<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Backend;

use Dwenzel\FortletPublisher\Backend\RecordPublishButtons;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\ContextMenu\PageContextMenuProvider;
use Dwenzel\FortletPublisher\ContextMenu\RecordContextMenuProvider;
use Dwenzel\FortletPublisher\EventListener\AddPublishButtons;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDown\DropDownItem;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDownButton;
use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The buttons in the edit form of a record and the entries of its context menu.
 */
final class RecordPublishButtonsTest extends FunctionalTestCase
{
    private const ADMIN = 1;
    private const EDITOR = 4;
    private const EDITOR_WITHOUT_PERMISSION = 5;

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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/items.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/record-editors.csv');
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

    /**
     * @return array<string, list<array{string, string, string}>> label, action and target of the entries per button
     */
    private function buttons(int $user, string $table, int $uid): array
    {
        $backendUser = $this->setUpBackendUser($user);
        $language = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $result = [];
        foreach ($this->get(RecordPublishButtons::class)->buttons($table, $uid, $backendUser, $language) as $button) {
            self::assertInstanceOf(DropDownButton::class, $button);
            $entries = [];
            foreach ($button->getItems() as $item) {
                self::assertInstanceOf(DropDownItem::class, $item);
                $attributes = $item->getAttributes();
                self::assertSame($table, $attributes['data-fortlet-table'] ?? null);
                self::assertSame((string)$uid, $attributes['data-fortlet-uid'] ?? null);
                $entries[] = [(string)$item->getLabel(), (string)($attributes['data-fortlet-action'] ?? ''), (string)($attributes['data-fortlet-target'] ?? '')];
            }
            $result[$button->getLabel()] = $entries;
        }

        return $result;
    }

    private function provider(int $user, string $table, int $uid): RecordContextMenuProvider
    {
        $backendUser = $this->setUpBackendUser($user);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $provider = new RecordContextMenuProvider($this->get(RecordPublishButtons::class));
        $provider->setContext($table, (string)$uid, 'list');

        return $provider;
    }

    #[Test]
    public function editFormOfOneRecordNamesThatRecord(): void
    {
        $buttons = $this->get(RecordPublishButtons::class);

        $record = $buttons->editedRecord(self::editForm(['tx_fortlettest_contact' => [11 => 'edit']]));

        self::assertNotNull($record);
        self::assertSame(['tx_fortlettest_contact', 11], [$record->table, $record->uid]);
        self::assertNull($buttons->editedRecord(self::editForm(['pages' => [601 => 'edit']])), 'pages have their own buttons');
        self::assertNull($buttons->editedRecord(self::editForm(['tx_fortlettest_contact' => [11 => 'edit', 12 => 'edit']])), 'two records');
        self::assertNull($buttons->editedRecord(self::editForm(['tx_fortlettest_contact' => [11 => 'new']])), 'new record');
    }

    #[Test]
    public function aRecordOfAMappedTableOffersPublishingWithItsState(): void
    {
        self::assertSame(
            ['Publish' => [['Preview (not published)', 'publish', 'preview']]],
            $this->buttons(self::EDITOR, 'tx_fortlettest_contact', 11),
        );
    }

    #[Test]
    public function aPublishedRecordCanBeRemoved(): void
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('items')->get('preview');
        self::assertNotNull($target);
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('tx_fortlettest_contact', 11), $target, 'id', PublicationKind::Item, 'sent', new \DateTimeImmutable('+1 hour'));

        $buttons = $this->buttons(self::EDITOR, 'tx_fortlettest_contact', 11);

        self::assertSame([['Preview', 'remove', 'preview']], $buttons['Unpublish'] ?? null);
        self::assertStringStartsWith('Preview (published', $buttons['Publish'][0][0] ?? '');
    }

    #[Test]
    public function noButtonsWithoutPermissionOrMapping(): void
    {
        self::assertSame([], $this->buttons(self::EDITOR_WITHOUT_PERMISSION, 'tx_fortlettest_contact', 11), 'no permission for the target');
        self::assertSame([], $this->buttons(self::ADMIN, 'tx_fortlettest_panel', 61), 'unmapped table');
        self::assertSame([], $this->buttons(self::ADMIN, 'tx_fortlettest_contact', 99), 'missing record');
    }

    #[Test]
    public function contextMenuOffersPublishingAndRemoving(): void
    {
        $provider = $this->provider(self::EDITOR, 'tx_fortlettest_contact', 11);

        self::assertTrue($provider->canHandle());
        $items = $provider->addItems([]);
        $submenu = $items['fortlet'] ?? null;
        self::assertIsArray($submenu);
        self::assertIsArray($submenu['childItems'] ?? null);
        /** @var array<string, array<string, mixed>> $children */
        $children = $submenu['childItems'];
        self::assertSame(['fortletPublishRecord_preview', 'fortletRemoveRecord_preview'], array_keys($children));
        self::assertSame('Publish to Preview', $children['fortletPublishRecord_preview']['label'] ?? null);
        self::assertSame('publishRecord', $children['fortletPublishRecord_preview']['callbackAction'] ?? null);
        self::assertSame([
            'data-callback-module' => PageContextMenuProvider::MODULE,
            'data-target' => 'preview',
            'data-action' => 'remove',
        ], $children['fortletRemoveRecord_preview']['additionalAttributes'] ?? null);
    }

    #[Test]
    public function contextMenuOffersNothingWithoutPermissionOrMapping(): void
    {
        self::assertFalse($this->provider(self::EDITOR_WITHOUT_PERMISSION, 'tx_fortlettest_contact', 11)->canHandle(), 'no permission');
        self::assertFalse($this->provider(self::ADMIN, 'tx_fortlettest_panel', 61)->canHandle(), 'unmapped table');
        self::assertFalse($this->provider(self::ADMIN, 'pages', 601)->canHandle(), 'pages');
    }

    #[Test]
    public function listenerAddsTheButtonsToTheEditFormOfARecord(): void
    {
        $this->setUpBackendUser(self::EDITOR);
        $request = self::editForm(['tx_fortlettest_contact' => [11 => 'edit']]);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $arguments = [[], GeneralUtility::makeInstance(ButtonBar::class)];
        $class = new \ReflectionClass(ModifyButtonBarEvent::class);
        if (($class->getConstructor()?->getNumberOfParameters() ?? 0) > 2) {
            $arguments[] = $request;
        }
        $event = $class->newInstanceArgs($arguments);

        $this->get(AddPublishButtons::class)($event);

        $left = $event->getButtons()[ButtonBar::BUTTON_POSITION_LEFT] ?? [];
        self::assertSame([90], array_keys($left));
        self::assertCount(1, $left[90]);
        self::assertInstanceOf(DropDownButton::class, $left[90][0]);
        self::assertSame('Publish', $left[90][0]->getLabel());
    }

    /**
     * Ada of the site whose contacts follow their pages, published a day ago; edited since when asked.
     */
    private function publishedFollowingContact(bool $edited): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/follow.csv');
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('follow')->get('preview');
        self::assertNotNull($target);
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('tx_fortlettest_contact', 21), $target, 'id', PublicationKind::Item, 'sent', new \DateTimeImmutable('-1 day'));
        $this->getConnectionPool()->getConnectionForTable('tx_fortlettest_contact')
            ->update('tx_fortlettest_contact', ['tstamp' => $edited ? time() : time() - 2 * 86400], ['uid' => 21]);
    }

    #[Test]
    public function aRecordThatFollowsItsPagesOffersOnlyAnUpdateWhenEdited(): void
    {
        $this->publishedFollowingContact(true);

        self::assertSame(['Update' => [['Update on Preview', 'update', 'preview']]], $this->buttons(self::ADMIN, 'tx_fortlettest_contact', 21));
        $provider = $this->provider(self::ADMIN, 'tx_fortlettest_contact', 21);
        self::assertTrue($provider->canHandle());
        $submenu = $provider->addItems([])['fortlet'] ?? null;
        self::assertIsArray($submenu);
        self::assertIsArray($submenu['childItems'] ?? null);
        /** @var array<string, array<string, mixed>> $children */
        $children = $submenu['childItems'];
        self::assertSame(['fortletUpdateRecord_preview'], array_keys($children));
        self::assertSame('Update on Preview', $children['fortletUpdateRecord_preview']['label'] ?? null);
        $attributes = $children['fortletUpdateRecord_preview']['additionalAttributes'] ?? null;
        self::assertIsArray($attributes);
        self::assertSame('update', $attributes['data-action'] ?? null);
    }

    #[Test]
    public function aRecordThatFollowsItsPagesOffersNothingWhenUnchangedOrNotOnTheTarget(): void
    {
        $this->publishedFollowingContact(false);

        self::assertSame([], $this->buttons(self::ADMIN, 'tx_fortlettest_contact', 21), 'unchanged');
        self::assertSame([], $this->buttons(self::ADMIN, 'tx_fortlettest_contact', 22), 'on no target');
        self::assertFalse($this->provider(self::ADMIN, 'tx_fortlettest_contact', 21)->canHandle());
        self::assertFalse($this->provider(self::ADMIN, 'tx_fortlettest_contact', 22)->canHandle());
    }
}
