<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Controller;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Controller\UsageController;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class UsageControllerTest extends FunctionalTestCase
{
    private const ADMIN = 1;
    private const EDITOR = 4;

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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/follow.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/usage.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/record-editors.csv');
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('follow')->get('preview');
        self::assertNotNull($target);
        foreach ([651, 652] as $page) {
            $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('pages', $page), $target, 'id-' . $page, PublicationKind::Page, 'sent', new \DateTimeImmutable('+1 hour'));
        }
    }

    /**
     * @param array<string, string> $parameters
     * @return array{int, array<string, mixed>}
     */
    private function request(int $user, array $parameters): array
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser($user));
        $response = $this->get(UsageController::class)->handle(
            (new ServerRequest('https://www.example.org/typo3/ajax/fortlet-publisher/usage', 'GET'))->withQueryParams($parameters),
        );
        /** @var array<string, mixed> $json */
        $json = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        return [$response->getStatusCode(), $json];
    }

    #[Test]
    public function pagesAreListedPublishedFirst(): void
    {
        [$status, $json] = $this->request(self::ADMIN, ['table' => 'tx_fortlettest_contact', 'uid' => '21', 'target' => 'preview']);

        self::assertSame(200, $status, (string)json_encode($json));
        self::assertSame(['Ada', 'Preview', 4, 2, 1, 1, 0], [$json['title'], $json['target'], $json['total'], $json['published'], $json['page'], $json['pageCount'], $json['notShown']]);
        self::assertIsArray($json['pages']);
        self::assertSame(['Contact', 'Team', 'Hidden', 'Mannschaft'], array_column($json['pages'], 'title'));
        self::assertSame([true, true, false, false], array_column($json['pages'], 'published'));
        $hidden = $json['pages'][2];
        self::assertIsArray($hidden);
        self::assertSame('notPublished', $hidden['state']);
        self::assertIsString($hidden['stateText']);
        self::assertIsString($hidden['path']);
        self::assertIsString($hidden['url']);
        self::assertStringContainsString('hidden in TYPO3', $hidden['stateText']);
        self::assertStringContainsString('/Follow/', $hidden['path']);
        self::assertStringContainsString('fortlet-publisher', $hidden['url']);
        self::assertStringContainsString('id=654', $hidden['url']);
    }

    #[Test]
    public function aPageBeyondTheLastShowsTheLast(): void
    {
        [, $json] = $this->request(self::ADMIN, ['table' => 'tx_fortlettest_contact', 'uid' => '21', 'target' => 'preview', 'page' => '7']);

        self::assertSame(1, $json['page']);
    }

    #[Test]
    public function requestsAreRefused(): void
    {
        self::assertSame(400, $this->request(self::ADMIN, ['table' => 'tx_fortlettest_contact', 'uid' => 'x', 'target' => 'preview'])[0]);
        self::assertSame(400, $this->request(self::ADMIN, ['table' => 'tt_content', 'uid' => '6510', 'target' => 'preview'])[0], 'unmapped table');
        self::assertSame(400, $this->request(self::ADMIN, ['table' => 'tx_fortlettest_contact', 'uid' => '21', 'target' => 'nowhere'])[0]);
        // the editor's mount is the other site
        self::assertSame(403, $this->request(self::EDITOR, ['table' => 'tx_fortlettest_contact', 'uid' => '21', 'target' => 'preview'])[0]);
    }
}
