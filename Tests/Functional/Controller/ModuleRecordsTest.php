<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Controller;

use Dwenzel\FortletPublisher\Configuration\Target;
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
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The records of the selected page or folder in the publishing module.
 */
final class ModuleRecordsTest extends FunctionalTestCase
{
    private const ADMIN = 1;
    private const LISTER = 6;
    private const CONTACTS = 'tx_fortlettest_contact';
    private const PANELS = 'tx_fortlettest_panel';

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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/listing.csv');
        $this->get(ReferenceIndex::class)->updateIndex(false);
    }

    private function target(): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('listing')->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    /**
     * Records the item as published an hour after the records were last changed, or before
     * that, so that it counts as edited since.
     */
    private function published(string $table, int $uid, bool $edited = false): void
    {
        $this->get(PublicationRepository::class)->recordSuccess(
            new RecordReference($table, $uid),
            $this->target(),
            'id-' . $table . '-' . $uid,
            PublicationKind::Item,
            'sent',
            new \DateTimeImmutable('@' . ($edited ? 1700000000 - 3600 : 1700000000 + 3600)),
        );
    }

    /**
     * @param array<string, mixed> $query
     */
    private function render(array $query, int $user = self::ADMIN): string
    {
        $backendUser = $this->setUpBackendUser($user);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $module = $this->get(ModuleProvider::class)->getModule(PublishModuleController::MODULE, $backendUser);
        self::assertNotNull($module, 'the user may access the module');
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
     * The rows of a table's section, as uid => the row's HTML.
     *
     * @return array<int, string>
     */
    private static function rows(string $html, string $table): array
    {
        $start = strpos($html, 'data-fortlet-module-records="' . $table . '"');
        if ($start === false) {
            return [];
        }
        $end = strpos($html, '</section>', $start);
        $section = substr($html, $start, ($end === false ? strlen($html) : $end) - $start);
        preg_match_all('/<tr data-uid="(\d+)" data-fortlet-module-record="[^"]+">(.*?)<\/tr>/s', $section, $matches, PREG_SET_ORDER);
        $rows = [];
        foreach ($matches as $match) {
            $rows[(int)$match[1]] = $match[2];
        }

        return $rows;
    }

    #[Test]
    public function aFolderListsItsRecordsByLabelFiftyPerPage(): void
    {
        $html = $this->render(['id' => 679]);

        $rows = self::rows($html, self::CONTACTS);
        self::assertSame(range(1000, 1049), array_keys($rows));
        self::assertStringContainsString('Person 001', $rows[1000]);
        self::assertStringContainsString('Page 1 of 3, 120 records', $html);
        self::assertStringContainsString('follows its pages', $html);
        self::assertStringContainsString('published on its own', $html);

        $last = self::rows($this->render(['id' => 679, 'recordPage' => [self::CONTACTS => 3]]), self::CONTACTS);
        self::assertSame(range(1100, 1119), array_keys($last));
    }

    #[Test]
    public function recordsOnAnOrdinaryPageAreListedBelowItsPages(): void
    {
        $html = $this->render(['id' => 671]);

        self::assertStringContainsString('Talks', $html);
        self::assertSame([32, 33, 31], array_keys(self::rows($html, self::CONTACTS)));
        self::assertGreaterThan(strpos($html, 'Talks'), strpos($html, 'data-fortlet-module-records'));
    }

    #[Test]
    public function recordsOfUnmappedTablesAreNotListed(): void
    {
        $html = $this->render(['id' => 679]);

        self::assertStringNotContainsString('data-fortlet-module-records="tt_content"', $html);
        self::assertStringNotContainsString('Loose element', $html);
    }

    #[Test]
    public function theFilterListsTheEditedRecordsWithoutPaging(): void
    {
        foreach ([1000, 1001, 1002, 1003] as $uid) {
            $this->published(self::CONTACTS, $uid, true);
        }
        $this->published(self::CONTACTS, 1004);

        $html = $this->render(['id' => 679, 'filter' => 1, 'target' => 'preview', 'states' => ['edited']]);

        self::assertSame([1000, 1001, 1002, 1003], array_keys(self::rows($html, self::CONTACTS)));
        self::assertStringNotContainsString('data-fortlet-records-paging', $html);
        // no panel is edited: the table is left out
        self::assertSame([], self::rows($html, self::PANELS));
    }

    #[Test]
    public function ownRecordsOfferTheActionsOfAPageAlone(): void
    {
        $this->published(self::CONTACTS, 1001);
        $this->published(self::CONTACTS, 1002, true);

        $rows = self::rows($this->render(['id' => 679]), self::CONTACTS);

        self::assertStringContainsString('data-fortlet-record-action="publish"', $rows[1000]);
        self::assertStringNotContainsString('data-fortlet-record-action="remove"', $rows[1000]);
        self::assertStringNotContainsString('data-fortlet-record-action="publish"', $rows[1001]);
        self::assertStringContainsString('data-fortlet-record-action="remove"', $rows[1001]);
        self::assertStringContainsString('data-fortlet-record-action="publish"', $rows[1002]);
        self::assertStringContainsString('data-fortlet-record-action="remove"', $rows[1002]);
        self::assertStringNotContainsString('data-fortlet-record-action="update"', $rows[1002]);
        // hidden: publishing is refused with the reason
        $last = self::rows($this->render(['id' => 679, 'recordPage' => [self::CONTACTS => 3]]), self::CONTACTS);
        self::assertStringContainsString('data-fortlet-record-refused', $last[1119]);
        self::assertStringContainsString('Hidden records are not published.', $last[1119]);
    }

    #[Test]
    public function recordsThatFollowTheirPagesOfferOnlyAnUpdateWhenEdited(): void
    {
        $this->published(self::PANELS, 42, true);

        $rows = self::rows($this->render(['id' => 679]), self::PANELS);

        self::assertStringNotContainsString('data-fortlet-record-action', $rows[41]);
        self::assertStringContainsString('data-fortlet-record-action="update"', $rows[42]);
        self::assertStringNotContainsString('data-fortlet-record-action="publish"', $rows[42]);
        self::assertStringNotContainsString('data-fortlet-record-action="remove"', $rows[42]);
    }

    #[Test]
    public function eachRowShowsItsUsageOnTheFiltersTarget(): void
    {
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('pages', 672), $this->target(), 'id-672', PublicationKind::Page, 'sent', new \DateTimeImmutable('@1700003600'));

        $rows = self::rows($this->render(['id' => 671]), self::CONTACTS);

        self::assertStringContainsString('used on 1 page(s), 1 published', $rows[31]);
        self::assertStringContainsString('data-fortlet-usage', $rows[31]);
        self::assertStringContainsString('not used', $rows[32]);
        self::assertStringNotContainsString('data-fortlet-usage', $rows[32]);
    }

    #[Test]
    public function theListedRecordsOfOwnEntriesCanBePublished(): void
    {
        $html = $this->render(['id' => 679]);

        self::assertStringContainsString('data-fortlet-module-action="records"', $html);
        self::assertStringContainsString('Publish the listed records (120)', $html);
    }

    #[Test]
    public function tablesTheUserMayNotReadAreNotListed(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['perms_everybody' => 31], ['uid' => 679]);

        $html = $this->render(['id' => 679], self::LISTER);

        self::assertCount(50, self::rows($html, self::CONTACTS));
        self::assertStringNotContainsString('data-fortlet-module-records="' . self::PANELS . '"', $html);
    }
}
