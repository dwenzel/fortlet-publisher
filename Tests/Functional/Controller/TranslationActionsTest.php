<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Controller;

use Dwenzel\FortletPublisher\Backend\PublishButtons;
use Dwenzel\FortletPublisher\Client\TypeList;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Controller\PageActionController;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Mapping\FileDigests;
use Dwenzel\FortletPublisher\Mapping\FileUsageCollector;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\PageTranslations;
use Dwenzel\FortletPublisher\Mapping\TypeCheck;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Publication\ReferencedItems;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\SubtreeSelector;
use Dwenzel\FortletPublisher\Shared\SharedOffer;
use Dwenzel\FortletPublisher\Shared\SharedPublisher;
use Dwenzel\FortletPublisher\Shared\SharedSourceRegistry;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDown\DropDownItem;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDownButton;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Publishing and removing page translations from the backend.
 */
final class TranslationActionsTest extends FunctionalTestCase
{
    private const NAMESPACE = '8a6e2f10-4b3c-4d7a-9c21-5e0f7b3a1d42';

    protected array $testExtensionsToLoad = [
        'dwenzel/fortlet-publisher',
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Extensions/fortlet_test',
    ];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    private FakeTargetClient $client;

    private BackendUserAuthentication $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/translations.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/be_users.csv');
        $this->user = $this->setUpBackendUser(1);
        $this->client = new FakeTargetClient();
        $this->client->types = TypeList::fromSummaries([
            ['kind' => 'page', 'name' => 'page', 'slots' => ['main' => []]],
            ['kind' => 'item', 'name' => 'text', 'slots' => []],
            ['kind' => 'item', 'name' => 'linked', 'slots' => []],
            ['kind' => 'item', 'name' => 'contacts', 'slots' => ['people' => []]],
            ['kind' => 'item', 'name' => 'columns', 'slots' => ['left' => [], 'right' => []]],
            ['kind' => 'item', 'name' => 'person', 'slots' => []],
        ]);
    }

    /**
     * @param array<string, string> $body
     * @return array{success: bool, title: string, message: string}
     */
    private function request(array $body): array
    {
        $controller = new PageActionController(
            $this->get(SiteFinder::class),
            $this->get(TargetRegistry::class),
            $this->get(PublishPermission::class),
            $this->get(PageMapper::class),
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
        /** @var array{success: bool, title: string, message: string} $json */
        $json = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        return $json;
    }

    private function id(int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, 'pages', $uid);
    }

    /**
     * @return list<array{string, string}>
     */
    private function pageOperations(): array
    {
        return array_values(array_map(
            static fn(array $request): array => [$request[0], $request[2]],
            array_filter($this->client->requests, static fn(array $request): bool => str_ends_with($request[0], 'Page')),
        ));
    }

    #[Test]
    public function translationIsPublishedWithItsLanguage(): void
    {
        $json = $this->request(['page' => '9021', 'target' => 'preview', 'action' => 'publish']);

        self::assertTrue($json['success'], $json['message']);
        self::assertSame([['batch:publishPage', $this->id(9021)]], $this->pageOperations(), 'with the English contact');
        $publication = $this->get(PublicationRepository::class)->find(new RecordReference('pages', 9021), 'preview');
        self::assertSame(1, $publication?->source->language);
    }

    #[Test]
    public function translationIsRefusedByATargetWithoutItsLanguage(): void
    {
        $json = $this->request(['page' => '9021', 'target' => 'german', 'action' => 'publish']);

        self::assertFalse($json['success']);
        self::assertSame([], $this->client->requests);
    }

    #[Test]
    public function pageWithTranslationsIsPublishedInOneRequest(): void
    {
        $json = $this->request(['page' => '902', 'target' => 'preview', 'action' => 'publishWithTranslations']);

        self::assertTrue($json['success'], $json['message']);
        self::assertStringContainsString('with 3 translations', $json['message']);
        self::assertStringContainsString('Squadra', $json['message'], 'the Italian translation cannot be published');
        self::assertSame([
            ['batch:publishPage', $this->id(902)],
            ['batch:publishPage', $this->id(9021)],
            ['batch:publishPage', $this->id(9022)],
            ['batch:publishPage', $this->id(9024)],
        ], $this->pageOperations());
        self::assertSame(1, $this->client->batches);
    }

    #[Test]
    public function failedCheckOfTypesIsRecordedForEveryPageOfTheRequest(): void
    {
        $this->client->types = TypeList::fromSummaries([
            ['kind' => 'page', 'name' => 'page', 'slots' => ['main' => []]],
        ]);

        $json = $this->request(['page' => '902', 'target' => 'preview', 'action' => 'publishWithTranslations']);

        self::assertFalse($json['success']);
        self::assertSame([], $this->client->requests, 'nothing is sent');
        foreach ([902, 9021, 9022, 9024] as $uid) {
            $publication = $this->get(PublicationRepository::class)->find(new RecordReference('pages', $uid), 'preview');
            self::assertNotNull($publication?->failedAt, 'page ' . $uid . ' is recorded as failed');
            self::assertStringContainsString('does not define', $publication->failureMessage);
        }
    }

    #[Test]
    public function removingAPageRemovesItsTranslationsFromTheTarget(): void
    {
        $this->request(['page' => '902', 'target' => 'preview', 'action' => 'publishWithTranslations']);
        $this->client->requests = [];

        $json = $this->request(['page' => '902', 'target' => 'preview', 'action' => 'remove']);

        self::assertTrue($json['success'], $json['message']);
        self::assertSame([
            ['batch:removePage', $this->id(9021)],
            ['batch:removePage', $this->id(9022)],
            ['batch:removePage', $this->id(9024)],
            ['batch:removePage', $this->id(902)],
        ], $this->pageOperations());
    }

    /**
     * @return array<string, list<array{string, string}>> label and action of the entries, per button
     */
    private function buttons(int $pageUid): array
    {
        $language = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->user);
        $result = [];
        foreach ($this->get(PublishButtons::class)->buttons($pageUid, $this->user, $language) as $button) {
            self::assertInstanceOf(DropDownButton::class, $button);
            foreach ($button->getItems() as $item) {
                if ($item instanceof DropDownItem) {
                    $attributes = $item->getAttributes();
                    $result[$button->getLabel()][] = [(string)$item->getLabel(), (string)($attributes['data-fortlet-action'] ?? $attributes['data-fortlet-queue'] ?? '')];
                }
            }
        }

        return $result;
    }

    #[Test]
    public function translationGetsEntriesOnlyForTargetsOfItsLanguage(): void
    {
        $buttons = $this->buttons(9021);

        self::assertSame([['Preview (not published)', 'publish']], $buttons['Publish'] ?? null);
    }

    #[Test]
    public function defaultPageOffersPublishingWithTranslations(): void
    {
        $entries = $this->buttons(902)['Publish'] ?? [];

        self::assertContains(['Preview with translations', 'publishWithTranslations'], $entries);
        self::assertNotContains(['German with translations', 'publishWithTranslations'], $entries);
    }

    #[Test]
    public function subpagesOfATranslationAreTheTranslationsOfItsLanguage(): void
    {
        $selector = $this->get(SubtreeSelector::class);

        self::assertSame([9011 => 0, 9021 => 1], $selector->select(9011, QueueAction::Publish, 'preview', $this->user)->pages);
        self::assertTrue($selector->hasSubpages(9011));
        self::assertFalse($selector->hasSubpages(9021));
    }
}
