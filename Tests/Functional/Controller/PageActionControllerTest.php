<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Controller;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\TypeList;
use Dwenzel\FortletPublisher\Client\Violation;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Controller\PageActionController;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Mapping\FileDigests;
use Dwenzel\FortletPublisher\Mapping\FileUsage;
use Dwenzel\FortletPublisher\Mapping\FileUsageCollector;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\PageTranslations;
use Dwenzel\FortletPublisher\Mapping\TypeCheck;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Publication\ReferencedItems;
use Dwenzel\FortletPublisher\Shared\SharedOffer;
use Dwenzel\FortletPublisher\Shared\SharedPublisher;
use Dwenzel\FortletPublisher\Shared\SharedSourceRegistry;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Tests\Support\RecordingPageMapper;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageActionControllerTest extends FunctionalTestCase
{
    private const NAMESPACE = '3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10';
    /** 15 April 2026, 12:00 UTC */
    private const NOW = 1776254400;
    /** start time of "Campaign" and "Teaser" in the time windows fixture */
    private const STARTS_AT = 1776672000;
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

    private FakeTargetClient $client;

    private ?PageMapper $mapper = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/content-pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/content-elements.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/ancestors.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/shared.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/time-windows.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/shortcuts.csv');
        $this->client = new FakeTargetClient();
    }

    /**
     * @param array<string, mixed> $body
     * @return array{int, array{success: bool, title: string, message: string, violations: list<array{location: string, message: string}>}, string}
     */
    private function request(?int $user, array $body): array
    {
        if ($user === null) {
            unset($GLOBALS['BE_USER']);
        } else {
            $this->setUpBackendUser($user);
        }
        $controller = new PageActionController(
            $this->get(SiteFinder::class),
            $this->get(TargetRegistry::class),
            $this->get(PublishPermission::class),
            $this->mapper ?? $this->get(PageMapper::class),
            new Publisher($this->client, $this->get(PublicationRepository::class), new CanonicalJson(), $this->get(Context::class), new FileUploader($this->client, $this->get(FileDigests::class))),
            $this->get(FortletIdGenerator::class),
            $this->get(LanguageServiceFactory::class),
            $this->client,
            new TypeCheck(),
            new SharedOffer($this->get(SiteFinder::class), $this->get(MappingRegistry::class)),
            new SharedPublisher($this->get(SharedSourceRegistry::class), $this->client, $this->get(FileUsageCollector::class), new FileUploader($this->client, $this->get(FileDigests::class))),
            $this->get(PublicationRepository::class),
            new ReferencedItems($this->get(PublicationRepository::class), new CanonicalJson()),
            $this->get(PageTranslations::class),
        );
        $response = $controller->handle(
            (new ServerRequest('https://www.example.org/typo3/ajax/fortlet-publisher/page', 'POST'))->withParsedBody($body),
        );
        $raw = (string)$response->getBody();
        /** @var array{success: bool, title: string, message: string, violations: list<array{location: string, message: string}>} $json */
        $json = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        return [$response->getStatusCode(), $json, $raw];
    }

    private function id(int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, 'pages', $uid);
    }

    private function recorded(int $uid, string $target): bool
    {
        return $this->get(PublicationRepository::class)->find(new RecordReference('pages', $uid), $target) !== null;
    }

    #[Test]
    public function publishSendsTheMappedPageAndRecordsItForThatTargetOnly(): void
    {
        [$status, $json] = $this->request(self::EDITOR, ['page' => '3', 'target' => 'preview', 'action' => 'publish']);

        self::assertSame(200, $status);
        self::assertTrue($json['success']);
        self::assertStringContainsString('"Team"', $json['message']);
        self::assertStringContainsString('Preview', $json['message']);
        self::assertSame('publishPage', $this->client->requests[0][0]);
        self::assertSame('preview', $this->client->requests[0][1]);
        self::assertSame($this->id(3), $this->client->requests[0][2]);
        self::assertSame($this->get(PageMapper::class)->map(3)->document, $this->client->requests[0][3]);
        self::assertTrue($this->recorded(3, 'preview'));
        self::assertFalse($this->recorded(3, 'production'));
    }

    #[Test]
    public function publishMapsThePageForTheChosenTarget(): void
    {
        $this->mapper = new RecordingPageMapper($this->get(PageMapper::class));

        $this->request(self::ADMIN, ['page' => '3', 'target' => 'production', 'action' => 'publish']);

        self::assertSame([[3, 'production']], $this->mapper->mapped);
    }

    #[Test]
    public function publishRecordsTheFilesThePageUsed(): void
    {
        $this->mapper = new RecordingPageMapper($this->get(PageMapper::class));
        $this->mapper->files = new FileUsage([3], [['tt_content', 12, 'image']]);

        $this->request(self::EDITOR, ['page' => '3', 'target' => 'preview', 'action' => 'publish']);

        self::assertEquals(new FileUsage([3], [['tt_content', 12, 'image']]), $this->get(PublicationRepository::class)->usageOf(new RecordReference('pages', 3), 'preview'));
    }

    #[Test]
    public function removeDeletesThePageOnTheTargetAndForgetsTheRecord(): void
    {
        $this->request(self::EDITOR, ['page' => 3, 'target' => 'preview', 'action' => 'publish']);
        [$status, $json] = $this->request(self::EDITOR, ['page' => 3, 'target' => 'preview', 'action' => 'remove']);

        self::assertSame(200, $status);
        self::assertTrue($json['success']);
        self::assertSame(['removePage', 'preview', $this->id(3), null], $this->client->requests[1]);
        self::assertFalse($this->recorded(3, 'preview'));
    }

    private function at(int $timestamp): void
    {
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . $timestamp)));
    }

    #[Test]
    public function publishingBeforeTheStartTimeRecordsAWait(): void
    {
        $this->at(self::NOW);

        [$status, $json] = $this->request(self::EDITOR, ['page' => 300, 'target' => 'preview', 'action' => 'publish']);

        self::assertSame(200, $status);
        self::assertTrue($json['success']);
        self::assertStringContainsString('"Campaign"', $json['message']);
        self::assertStringContainsString('Preview', $json['message']);
        self::assertStringContainsString(BackendUtility::datetime(self::STARTS_AT), $json['message']);
        self::assertSame([], $this->client->requests);
        $record = $this->get(PublicationRepository::class)->find(new RecordReference('pages', 300), 'preview');
        self::assertNotNull($record);
        self::assertSame(self::STARTS_AT, $record->waitsUntil?->getTimestamp());
        self::assertFalse($record->isPublished());
    }

    #[Test]
    public function removingAWaitingPageEndsTheWait(): void
    {
        $this->at(self::NOW);
        $this->request(self::EDITOR, ['page' => 300, 'target' => 'preview', 'action' => 'publish']);

        [$status, $json] = $this->request(self::EDITOR, ['page' => 300, 'target' => 'preview', 'action' => 'remove']);

        self::assertSame(200, $status);
        self::assertTrue($json['success']);
        self::assertSame([], $this->client->requests);
        self::assertFalse($this->recorded(300, 'preview'));
    }

    #[Test]
    public function removingAPublishedWaitingPageRemovesIt(): void
    {
        $this->at(self::NOW);
        $this->request(self::EDITOR, ['page' => 3, 'target' => 'preview', 'action' => 'publish']);
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['starttime' => self::STARTS_AT], ['uid' => 3]);
        $this->request(self::EDITOR, ['page' => 3, 'target' => 'preview', 'action' => 'publish']);
        self::assertTrue($this->get(PublicationRepository::class)->find(new RecordReference('pages', 3), 'preview')?->isWaiting());

        [$status, $json] = $this->request(self::EDITOR, ['page' => 3, 'target' => 'preview', 'action' => 'remove']);

        self::assertSame(200, $status);
        self::assertTrue($json['success']);
        self::assertSame(['removePage', 'preview', $this->id(3), null], $this->client->requests[1]);
        self::assertFalse($this->recorded(3, 'preview'));
    }

    #[Test]
    public function pageBelowAPageNotYetStartedDoesNotWait(): void
    {
        $this->at(self::NOW);

        [$status, $json] = $this->request(self::EDITOR, ['page' => 306, 'target' => 'preview', 'action' => 'publish']);

        self::assertSame(200, $status);
        self::assertFalse($json['success']);
        self::assertStringContainsString('"Teaser"', $json['message']);
        self::assertSame([], $this->client->requests);
        self::assertFalse($this->recorded(306, 'preview'));
    }

    #[Test]
    public function pageThatIsNotPublishableIsNotSent(): void
    {
        [$status, $json] = $this->request(self::EDITOR, ['page' => 4, 'target' => 'preview', 'action' => 'publish']);

        self::assertSame(200, $status);
        self::assertFalse($json['success']);
        self::assertStringContainsString('Links, mount points, backend sections, spacers, folders and recycler pages are not published.', $json['message']);
        self::assertSame([], $this->client->requests);
        self::assertFalse($this->recorded(4, 'preview'));
    }

    #[Test]
    public function rejectionShowsTheTargetsMessageAndViolations(): void
    {
        $this->client->willAnswer(Outcome::rejected(400, 'Invalid page', [new Violation('/parent', 'parent page is not stored')]));

        [$status, $json] = $this->request(self::EDITOR, ['page' => 3, 'target' => 'preview', 'action' => 'publish']);

        self::assertSame(200, $status);
        self::assertFalse($json['success']);
        self::assertStringContainsString('"Team"', $json['message']);
        self::assertStringContainsString('Preview rejected the page: Invalid page', $json['message']);
        self::assertSame([['location' => '/parent', 'message' => 'parent page is not stored']], $json['violations']);
        $record = $this->get(PublicationRepository::class)->find(new RecordReference('pages', 3), 'preview');
        self::assertNotNull($record);
        self::assertTrue($record->hasFailure());
    }

    /**
     * @return array<string, array{Outcome, string}>
     */
    public static function failures(): array
    {
        return [
            'API key refused' => [Outcome::notAuthorised(401, 'Unauthorized'), 'Preview refused the API key.'],
            'not reachable' => [Outcome::failed(null, 'Target "preview" (https://preview.example.org) could not be reached: timeout'), 'Preview could not be reached.'],
            'server error' => [Outcome::failed(500, 'Internal error'), 'Preview answered with an error: Internal error'],
            'conflict' => [Outcome::conflict(409, 'Embedded elsewhere'), 'Preview reports a conflict: Embedded elsewhere'],
        ];
    }

    #[Test]
    #[DataProvider('failures')]
    public function failureSaysWhy(Outcome $outcome, string $expected): void
    {
        $this->client->willAnswer($outcome);

        [$status, $json, $raw] = $this->request(self::EDITOR, ['page' => 3, 'target' => 'preview', 'action' => 'publish']);

        self::assertSame(200, $status);
        self::assertFalse($json['success']);
        self::assertStringContainsString($expected, $json['message']);
        self::assertStringNotContainsString('key-preview', $raw);
    }

    #[Test]
    public function removalRefusedByTheTargetKeepsThePagePublished(): void
    {
        $this->request(self::EDITOR, ['page' => 2, 'target' => 'preview', 'action' => 'publish']);
        $this->client->willAnswer(Outcome::rejected(400, 'Page has child pages'));

        [, $json] = $this->request(self::EDITOR, ['page' => 2, 'target' => 'preview', 'action' => 'remove']);

        self::assertFalse($json['success']);
        self::assertStringContainsString('Page has child pages', $json['message']);
        $record = $this->get(PublicationRepository::class)->find(new RecordReference('pages', 2), 'preview');
        self::assertNotNull($record);
        self::assertTrue($record->isPublished());
    }

    #[Test]
    public function adminMayPublishToEveryTarget(): void
    {
        [, $json] = $this->request(self::ADMIN, ['page' => 1, 'target' => 'production', 'action' => 'publish']);

        self::assertTrue($json['success']);
        self::assertTrue($this->recorded(1, 'production'));
    }

    /**
     * @return array<string, array{?int, array<string, mixed>, int, string}>
     */
    public static function refusals(): array
    {
        return [
            'no backend user' => [null, ['page' => 3, 'target' => 'preview', 'action' => 'publish'], 403, 'No backend user is logged in.'],
            'no permission for the target' => [self::EDITOR, ['page' => 3, 'target' => 'production', 'action' => 'publish'], 403, 'You may not publish to Production.'],
            'no permission for any target' => [self::EDITOR_WITHOUT_PERMISSION, ['page' => 3, 'target' => 'preview', 'action' => 'remove'], 403, 'You may not publish to Preview.'],
            'unknown target' => [self::EDITOR, ['page' => 3, 'target' => 'staging', 'action' => 'publish'], 400, 'no usable target "staging"'],
            'page outside the mounts' => [self::EDITOR, ['page' => 21, 'target' => 'preview', 'action' => 'publish'], 403, 'You may not access this page.'],
            'unknown page' => [self::ADMIN, ['page' => 99, 'target' => 'preview', 'action' => 'publish'], 403, 'You may not access this page.'],
            'missing action' => [self::EDITOR, ['page' => 3, 'target' => 'preview'], 400, 'The request is incomplete.'],
            'unknown action' => [self::EDITOR, ['page' => 3, 'target' => 'preview', 'action' => 'delete'], 400, 'The request is incomplete.'],
            'invalid page' => [self::EDITOR, ['page' => 'x', 'target' => 'preview', 'action' => 'publish'], 400, 'The request is incomplete.'],
        ];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[Test]
    #[DataProvider('refusals')]
    public function requestIsRefusedWithoutContactingTheTarget(?int $user, array $body, int $expectedStatus, string $expected): void
    {
        [$status, $json] = $this->request($user, $body);

        self::assertSame($expectedStatus, $status);
        self::assertFalse($json['success']);
        self::assertStringContainsString($expected, $json['message']);
        self::assertSame([], $this->client->requests);
        self::assertFalse($this->recorded(3, 'production'));
        self::assertFalse($this->recorded(3, 'preview'));
    }

    private static function contentTypes(bool $complete): TypeList
    {
        return TypeList::fromSummaries([
            ['name' => 'article', 'kind' => 'page', 'slots' => $complete ? ['main' => [], 'aside' => []] : ['main' => []]],
            ['name' => 'page', 'kind' => 'page', 'slots' => ['main' => [], 'aside' => []]],
            ...($complete ? [['name' => 'text', 'kind' => 'item', 'slots' => []]] : []),
        ]);
    }

    #[Test]
    public function pageIsCheckedAgainstTheTargetsTypes(): void
    {
        $this->client->types = self::contentTypes(false);

        [$status, $answer] = $this->request(self::ADMIN, ['page' => 41, 'target' => 'preview', 'action' => 'publish']);

        self::assertSame(200, $status);
        self::assertFalse($answer['success']);
        self::assertStringContainsString(
            'Preview does not define: the slot "aside" of the type "article", the item type "text".',
            $answer['message'],
        );
        self::assertSame([], $this->client->requests, 'nothing is sent');
        $publication = $this->get(PublicationRepository::class)->find(new RecordReference('pages', 41), 'preview');
        self::assertNotNull($publication, 'the failed attempt is recorded');
        self::assertNotNull($publication->failedAt);
        self::assertNull($publication->publishedAt, 'never published');
        self::assertStringContainsString('the item type "text"', $publication->failureMessage);
    }

    #[Test]
    public function typesOfSelectionsAreCheckedAgainstTheTarget(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/lists.csv');
        $this->client->types = TypeList::fromSummaries([
            ['kind' => 'page', 'name' => 'page', 'slots' => ['main' => []]],
            ['kind' => 'page', 'name' => 'news', 'slots' => []],
            ['kind' => 'item', 'name' => 'teaser-list', 'slots' => []],
        ]);

        [, $answer] = $this->request(self::ADMIN, ['page' => 703, 'target' => 'preview', 'action' => 'publish']);

        self::assertFalse($answer['success']);
        self::assertStringContainsString('Preview does not define: the page type "event".', $answer['message']);
        self::assertSame([], $this->client->requests, 'nothing is sent');
    }

    #[Test]
    public function unreachableTargetWhileReadingTypes(): void
    {
        $this->client->types = self::contentTypes(true);
        [, $first] = $this->request(self::ADMIN, ['page' => 41, 'target' => 'preview', 'action' => 'publish']);
        self::assertTrue($first['success'], $first['message']);
        $before = $this->get(PublicationRepository::class)->find(new RecordReference('pages', 41), 'preview');
        $this->client->requests = [];
        $this->client->types = Outcome::failed(null, 'Connection refused');

        [, $answer] = $this->request(self::ADMIN, ['page' => 41, 'target' => 'preview', 'action' => 'publish']);

        self::assertFalse($answer['success']);
        self::assertStringContainsString('could not be reached', $answer['message']);
        self::assertSame([], $this->client->requests);
        $after = $this->get(PublicationRepository::class)->find(new RecordReference('pages', 41), 'preview');
        self::assertNotNull($after);
        self::assertNotNull($after->failedAt, 'the failed attempt is recorded');
        self::assertSame('Connection refused', $after->failureMessage);
        self::assertEquals($before?->publishedAt, $after->publishedAt, 'the last success is kept');
        self::assertSame($before?->checksum, $after->checksum);
    }

    #[Test]
    public function successNamesTheElementsLeftOut(): void
    {
        $this->client->types = self::contentTypes(true);

        [, $answer] = $this->request(self::ADMIN, ['page' => 41, 'target' => 'preview', 'action' => 'publish']);

        self::assertTrue($answer['success'], $answer['message']);
        self::assertStringContainsString('6 content elements were not published:', $answer['message']);
        self::assertStringContainsString('1 hidden', $answer['message']);
        self::assertStringContainsString('2 outside their start and end time', $answer['message']);
        self::assertStringContainsString('1 restricted to user groups', $answer['message']);
        self::assertStringContainsString('1 of a type without mapping', $answer['message']);
        self::assertStringContainsString('1 in a column without slot', $answer['message']);
        self::assertSame('publishPage', $this->client->requests[0][0] ?? null);
    }

    #[Test]
    public function structureOnlyPagesAreNotChecked(): void
    {
        $this->request(self::ADMIN, ['page' => 1, 'target' => 'preview', 'action' => 'publish']);

        self::assertSame(0, $this->client->typeRequests);
        self::assertSame('publishPage', $this->client->requests[0][0] ?? null);
    }

    #[Test]
    public function pageBelowAHiddenPageNamesIt(): void
    {
        [$status, $answer] = $this->request(self::ADMIN, ['page' => 19, 'target' => 'preview', 'action' => 'publish']);

        self::assertSame(200, $status);
        self::assertFalse($answer['success']);
        self::assertStringContainsString('The page is below the hidden page "Secret".', $answer['message']);
        self::assertSame([], $this->client->requests);
    }

    #[Test]
    public function pageBelowAFolderIsPublishedBelowThePageAbove(): void
    {
        [, $answer] = $this->request(self::ADMIN, ['page' => 12, 'target' => 'preview', 'action' => 'publish']);

        self::assertTrue($answer['success'], $answer['message']);
        $document = $this->client->requests[0][3] ?? null;
        self::assertIsArray($document);
        self::assertSame($this->id(1), $document['parent']);
    }

    #[Test]
    public function sharedDocumentsArePublishedFromTheSiteRootPage(): void
    {
        [$status, $json] = $this->request(self::ADMIN, ['page' => 95, 'target' => 'preview', 'action' => 'shared']);

        self::assertSame(200, $status);
        self::assertSame(['lang@de-DE', 'lang@en-US', 'settings'], array_column($this->client->requests, 2));
        self::assertFalse($json['success'], 'one document of the fixture has no translation file');
        self::assertStringContainsString('2 of 5 shared document(s) could not be published on Preview:', $json['message']);
        self::assertStringContainsString('missing (de-DE): The translation file', $json['message']);
        self::assertStringContainsString('settings: The label "brand" is also the start of the label "brand.short"', $json['message']);
    }

    #[Test]
    public function sharedDocumentsAreRefusedOnOtherPages(): void
    {
        [$status, $json] = $this->request(self::ADMIN, ['page' => 1, 'target' => 'preview', 'action' => 'shared']);

        self::assertSame(400, $status);
        self::assertStringContainsString("from the site's root page", $json['message']);
        self::assertSame([], $this->client->requests);
    }

    /**
     * @return list<array{string, string}> operation and id of each request
     */
    private function operations(): array
    {
        return array_map(static fn(array $request): array => [$request[0], $request[2]], $this->client->requests);
    }

    private function contactId(int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid('2b7e4c91-5d3a-4f08-8c6e-1a9f3d7b5e24', 'tx_fortlettest_contact', $uid);
    }

    private function itemTypes(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/items.csv');
        $this->client->types = TypeList::fromSummaries([
            ['kind' => 'page', 'name' => 'page', 'slots' => ['main' => []]],
            ['kind' => 'item', 'name' => 'contact-list', 'slots' => ['people' => []]],
            ['kind' => 'item', 'name' => 'mixed', 'slots' => ['entries' => []]],
            ['kind' => 'item', 'name' => 'person', 'slots' => []],
        ]);
    }

    private function itemsPageId(int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid('2b7e4c91-5d3a-4f08-8c6e-1a9f3d7b5e24', 'pages', $uid);
    }

    #[Test]
    public function itemsAreSentBeforeThePageThatRefersToThem(): void
    {
        $this->itemTypes();

        [, $json] = $this->request(self::ADMIN, ['page' => '601', 'target' => 'preview', 'action' => 'publish']);

        self::assertTrue($json['success'], $json['message']);
        self::assertSame([
            ['batch:publishItem', $this->contactId(12)],
            ['batch:publishItem', $this->contactId(11)],
            ['batch:publishPage', $this->itemsPageId(601)],
        ], $this->operations());
        self::assertSame(1, $this->client->batches);
        $ada = $this->get(PublicationRepository::class)->find(new RecordReference('tx_fortlettest_contact', 11), 'preview');
        self::assertNotNull($ada);
        self::assertSame(PublicationKind::Item, $ada->kind);
        self::assertTrue($ada->isPublished());
    }

    #[Test]
    public function unchangedItemsAreNotSentAgainAndChangedOnesAre(): void
    {
        $this->itemTypes();
        $this->request(self::ADMIN, ['page' => '601', 'target' => 'preview', 'action' => 'publish']);
        $this->client->requests = [];

        $this->request(self::ADMIN, ['page' => '602', 'target' => 'preview', 'action' => 'publish']);
        self::assertSame([['publishPage', $this->itemsPageId(602)]], $this->operations(), 'Ada and Grace are on the target');

        $this->client->requests = [];
        $this->getConnectionPool()->getConnectionForTable('tx_fortlettest_contact')
            ->update('tx_fortlettest_contact', ['email' => 'ada@example.com'], ['uid' => 11]);
        $this->request(self::ADMIN, ['page' => '602', 'target' => 'preview', 'action' => 'publish']);
        self::assertSame([
            ['batch:publishItem', $this->contactId(11)],
            ['batch:publishPage', $this->itemsPageId(602)],
        ], $this->operations());
    }

    #[Test]
    public function aRejectedItemIsReportedWithThePagesAnswer(): void
    {
        $this->itemTypes();
        $this->client->willAnswer(
            Outcome::rejected(400, 'email is invalid'),
            Outcome::success(201),
            Outcome::rejected(400, 'a reference does not resolve'),
        );

        [, $json] = $this->request(self::ADMIN, ['page' => '601', 'target' => 'preview', 'action' => 'publish']);

        self::assertFalse($json['success']);
        self::assertStringContainsString('a reference does not resolve', $json['message']);
        self::assertStringContainsString('Grace: email is invalid', $json['message']);
        $grace = $this->get(PublicationRepository::class)->find(new RecordReference('tx_fortlettest_contact', 12), 'preview');
        self::assertNotNull($grace);
        self::assertTrue($grace->hasFailure());
        self::assertFalse($grace->isPublished());
    }

    #[Test]
    public function shortcutIsSentAsARedirectPage(): void
    {
        [$status, $json] = $this->request(self::EDITOR, ['page' => 330, 'target' => 'preview', 'action' => 'publish']);

        self::assertSame(200, $status);
        self::assertTrue($json['success']);
        self::assertSame('publishPage', $this->client->requests[0][0]);
        self::assertSame($this->id(330), $this->client->requests[0][2]);
        $document = $this->client->requests[0][3];
        self::assertIsArray($document);
        self::assertSame(['page' => $this->id(3)], $document['redirect']);
        self::assertArrayNotHasKey('type', $document);
        self::assertTrue($this->recorded(330, 'preview'));
    }

    #[Test]
    public function targetWithoutRedirectPagesRefusesTheShortcutAndTheFailureIsRecorded(): void
    {
        $this->client->willAnswer(Outcome::rejected(400, 'Invalid page', [new Violation('/redirect', 'unknown property')]));

        [, $json] = $this->request(self::EDITOR, ['page' => 330, 'target' => 'preview', 'action' => 'publish']);

        self::assertFalse($json['success']);
        self::assertStringContainsString('Preview rejected the page: Invalid page', $json['message']);
        $record = $this->get(PublicationRepository::class)->find(new RecordReference('pages', 330), 'preview');
        self::assertNotNull($record);
        self::assertTrue($record->hasFailure());
    }
}
