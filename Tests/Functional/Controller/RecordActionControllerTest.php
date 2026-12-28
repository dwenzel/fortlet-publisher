<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Controller;

use Dwenzel\FortletPublisher\Client\TypeList;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Controller\RecordActionController;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\FileDigests;
use Dwenzel\FortletPublisher\Mapping\ItemMapper;
use Dwenzel\FortletPublisher\Mapping\TypeCheck;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RecordActionControllerTest extends FunctionalTestCase
{
    private const NAMESPACE = '2b7e4c91-5d3a-4f08-8c6e-1a9f3d7b5e24';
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

    private FakeTargetClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/items.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/record-editors.csv');
        $this->client = new FakeTargetClient();
        $this->client->types = TypeList::fromSummaries([
            ['kind' => 'item', 'name' => 'person', 'slots' => []],
            ['kind' => 'item', 'name' => 'block', 'slots' => ['panels' => []]],
            ['kind' => 'item', 'name' => 'panel', 'slots' => []],
        ]);
    }

    /**
     * @param array<string, mixed> $body
     * @return array{int, array{success: bool, title: string, message: string, violations: list<array{location: string, message: string}>}}
     */
    private function request(?int $user, array $body): array
    {
        if ($user === null) {
            unset($GLOBALS['BE_USER']);
        } else {
            $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser($user));
        }
        $controller = new RecordActionController(
            $this->get(TargetRegistry::class),
            $this->get(PublishPermission::class),
            $this->get(ItemMapper::class),
            new Publisher($this->client, $this->get(PublicationRepository::class), new CanonicalJson(), $this->get(Context::class), new FileUploader($this->client, $this->get(FileDigests::class))),
            $this->get(FortletIdGenerator::class),
            $this->get(LanguageServiceFactory::class),
            $this->client,
            new TypeCheck(),
            $this->get(PublicationRepository::class),
        );
        $response = $controller->handle(
            (new ServerRequest('https://www.example.org/typo3/ajax/fortlet-publisher/record', 'POST'))->withParsedBody($body),
        );
        /** @var array{success: bool, title: string, message: string, violations: list<array{location: string, message: string}>} $json */
        $json = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        return [$response->getStatusCode(), $json];
    }

    private function id(string $table, int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, $table, $uid);
    }

    /**
     * @return list<array{string, string}>
     */
    private function requests(): array
    {
        return array_map(static fn(array $request): array => [$request[0], $request[2]], $this->client->requests);
    }

    #[Test]
    public function publishSendsTheItemOnlyAndRecordsIt(): void
    {
        [$status, $json] = $this->request(self::EDITOR, ['table' => 'tx_fortlettest_contact', 'uid' => '11', 'target' => 'preview', 'action' => 'publish']);

        self::assertSame(200, $status);
        self::assertTrue($json['success'], $json['message']);
        self::assertSame('"Ada" is published on Preview.', $json['message']);
        self::assertSame([['publishItem', $this->id('tx_fortlettest_contact', 11)]], $this->requests());
        $item = $this->client->requests[0][3];
        self::assertIsArray($item);
        self::assertSame(['name' => 'Ada', 'email' => 'ada@example.org'], $item['data'] ?? null);
        $publication = $this->get(PublicationRepository::class)->find(new RecordReference('tx_fortlettest_contact', 11), 'preview');
        self::assertNotNull($publication);
        self::assertSame(PublicationKind::Item, $publication->kind);
        self::assertTrue($publication->isPublished());
    }

    #[Test]
    public function removeRemovesTheItemOnly(): void
    {
        $this->request(self::EDITOR, ['table' => 'tx_fortlettest_contact', 'uid' => '11', 'target' => 'preview', 'action' => 'publish']);
        $this->client->requests = [];

        [, $json] = $this->request(self::EDITOR, ['table' => 'tx_fortlettest_contact', 'uid' => '11', 'target' => 'preview', 'action' => 'remove']);

        self::assertTrue($json['success'], $json['message']);
        self::assertSame([['removeItem', $this->id('tx_fortlettest_contact', 11)]], $this->requests());
        self::assertNull($this->get(PublicationRepository::class)->find(new RecordReference('tx_fortlettest_contact', 11), 'preview'));
    }

    #[Test]
    public function aHiddenRecordIsNotPublished(): void
    {
        [$status, $json] = $this->request(self::EDITOR, ['table' => 'tx_fortlettest_contact', 'uid' => '13', 'target' => 'preview', 'action' => 'publish']);

        self::assertSame(200, $status);
        self::assertFalse($json['success']);
        self::assertStringContainsString('"Hidden" could not be published on Preview.', $json['message']);
        self::assertSame([], $this->client->requests);
    }

    #[Test]
    public function aTypeTheTargetDoesNotDefineIsReported(): void
    {
        $this->client->types = TypeList::fromSummaries([]);

        [, $json] = $this->request(self::EDITOR, ['table' => 'tx_fortlettest_contact', 'uid' => '11', 'target' => 'preview', 'action' => 'publish']);

        self::assertFalse($json['success']);
        self::assertStringContainsString('"person"', $json['message']);
        self::assertSame([], $this->client->requests);
    }

    /**
     * @return array<string, array{?int, array<string, string>, int, string}>
     */
    public static function refusals(): array
    {
        $ada = ['table' => 'tx_fortlettest_contact', 'uid' => '11', 'target' => 'preview', 'action' => 'publish'];

        return [
            'no user' => [null, $ada, 403, 'refused.noUser'],
            'unknown action' => [self::ADMIN, ['action' => 'shared'] + $ada, 400, 'refused.badRequest'],
            'unknown table' => [self::ADMIN, ['table' => 'tx_missing'] + $ada, 400, 'refused.badRequest'],
            'pages' => [self::ADMIN, ['table' => 'pages', 'uid' => '601'] + $ada, 400, 'refused.badRequest'],
            'missing record' => [self::ADMIN, ['uid' => '99'] + $ada, 403, 'refused.recordAccess'],
            'no permission for the target' => [self::EDITOR_WITHOUT_PERMISSION, $ada, 403, 'Preview'],
            'table not readable' => [self::EDITOR_WITHOUT_PERMISSION, ['table' => 'tx_fortlettest_panel', 'uid' => '61'] + $ada, 403, 'refused.recordAccess'],
            'unmapped table' => [self::EDITOR, ['table' => 'tx_fortlettest_panel', 'uid' => '61'] + $ada, 400, 'tx_fortlettest_panel'],
            'unknown target' => [self::EDITOR, ['target' => 'production'] + $ada, 400, 'production'],
        ];
    }

    /**
     * @param array<string, string> $body
     */
    #[Test]
    #[DataProvider('refusals')]
    public function requestIsRefusedWithoutContactingTheTarget(?int $user, array $body, int $expectedStatus, string $expected): void
    {
        [$status, $json] = $this->request($user, $body);

        self::assertSame($expectedStatus, $status);
        self::assertFalse($json['success']);
        if (!str_starts_with($expected, 'refused.')) {
            self::assertStringContainsString($expected, $json['message']);
        }
        self::assertSame([], $this->client->requests);
        self::assertSame(0, $this->client->typeRequests);
    }

    #[Test]
    public function recordsOutsideASiteAreRefused(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_fortlettest_contact')
            ->insert('tx_fortlettest_contact', ['uid' => 30, 'pid' => 0, 'name' => 'Root']);

        [$status] = $this->request(self::ADMIN, ['table' => 'tx_fortlettest_contact', 'uid' => '30', 'target' => 'preview', 'action' => 'publish']);

        self::assertSame(403, $status, 'records on the root level have no page to check access with and belong to no site');
        self::assertSame([], $this->client->requests);
    }

    #[Test]
    public function aRecordThatFollowsItsPagesIsOnlyUpdated(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/follow.csv');
        $ada = ['table' => 'tx_fortlettest_contact', 'uid' => '21', 'target' => 'preview'];

        foreach (['publish', 'remove'] as $action) {
            [$status, $json] = $this->request(self::ADMIN, $ada + ['action' => $action]);
            self::assertSame(400, $status, $action);
            self::assertStringContainsString('follow the pages that use them', $json['message']);
        }
        [$status, $json] = $this->request(self::ADMIN, $ada + ['action' => 'update']);
        self::assertSame(400, $status);
        self::assertSame('The record is not on Preview; there is nothing to update.', $json['message']);
        self::assertSame([], $this->requests());

        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('follow')->get('preview');
        self::assertNotNull($target);
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('tx_fortlettest_contact', 21), $target, 'id', PublicationKind::Item, 'sent', new \DateTimeImmutable('-1 day'));
        [$status, $json] = $this->request(self::ADMIN, $ada + ['action' => 'update']);

        self::assertSame(200, $status);
        self::assertTrue($json['success'], $json['message']);
        self::assertSame('"Ada" is updated on Preview.', $json['message']);
        self::assertSame(['publishItem'], array_column($this->requests(), 0));
    }
}
