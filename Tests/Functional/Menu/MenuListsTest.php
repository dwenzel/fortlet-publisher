<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Menu;

use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\DataMapper;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class MenuListsTest extends FunctionalTestCase
{
    private const NAMESPACE = '0b7c6e1d-2a4f-4e8b-9c3d-5f6a7b8c9d01';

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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/menus.csv');
        // link pages: the field is `link` in TYPO3 14 and `url` before
        $field = $this->get(TcaSchemaFactory::class)->get('pages')->hasField('link') ? 'link' : 'url';
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        foreach ([
            [213, 'Partner', '', 'https://partner.example.org', 130],
            [218, 'Contact link', 'Contact', 't3://page?uid=221', 180],
            [225, 'www', '', 'www.example.org', 230],
            [226, 'Mail', '', 'mailto:office@example.org', 240],
        ] as [$uid, $title, $navTitle, $link, $sorting]) {
            $connection->insert('pages', [
                'uid' => $uid, 'pid' => 202, 'title' => $title, 'nav_title' => $navTitle, 'slug' => '/link-' . $uid,
                'doktype' => 3, $field => $link, 'sorting' => $sorting, 'perms_everybody' => 1,
            ]);
        }
    }

    private function id(int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, 'pages', $uid);
    }

    /**
     * @return array<mixed>|null
     */
    private function menus(int $uid): ?array
    {
        $navigation = $this->get(PageMapper::class)->map($uid)->document['navigation'] ?? [];
        self::assertIsArray($navigation);
        $menus = $navigation['menus'] ?? null;
        self::assertTrue($menus === null || is_array($menus));

        return $menus;
    }

    #[Test]
    public function footerFolderBecomesEntriesAsInTypo3Menus(): void
    {
        self::assertSame([
            ['page' => $this->id(210)],
            ['page' => $this->id(220), 'title' => 'Press'],
            ['url' => 'https://partner.example.org', 'title' => 'Partner'],
            ['page' => $this->id(221), 'title' => 'Contact'],
            ['page' => $this->id(230), 'title' => 'First'],
            ['page' => $this->id(220), 'title' => 'Chain'],
            ['url' => 'http://www.example.org', 'title' => 'www'],
        ], $this->menus(200)['footer'] ?? null, 'left out: kept out of menus, hidden, expired, members only, folder, '
            . 'shortcut to a spacer, random shortcut, e-mail link, not yet started');
    }

    #[Test]
    public function rootCarriesListsFromSiteSettings(): void
    {
        $menus = $this->menus(200);

        self::assertSame([], $menus['meta'] ?? null, 'a folder without visible pages is an empty menu');
        self::assertSame(
            [['page' => $this->id(204), 'values' => ['isSignLanguage' => true]]],
            $menus['accessibility'] ?? null,
            'the hidden page for plain language is left out',
        );
        self::assertSame(
            [['url' => 'https://partner.example.org', 'title' => 'Partner', 'values' => ['isPartner' => true]]],
            $menus['partners'] ?? null,
            'a source of the installation',
        );
    }

    #[Test]
    public function subSiteCarriesItsOwnFooterOnly(): void
    {
        self::assertSame(['footer' => [['page' => $this->id(242)]]], $this->menus(240));
    }

    #[Test]
    public function emptyFolderWithInheritAndOrdinaryPagesCarryNoList(): void
    {
        self::assertNull($this->menus(250), 'the footer folder holds only a hidden page');
        self::assertNull($this->menus(221));
    }

    #[Test]
    public function invalidEntryOfASourceRefusesThePage(): void
    {
        try {
            $this->get(PageMapper::class)->map(260);
            self::fail('The page must not be publishable');
        } catch (NotPublishable $e) {
            self::assertSame('menuEntry', $e->reason);
            self::assertSame('Entry 1 of the menu list "partners" cannot be sent: a link needs a title', $e->getMessage());
        }
    }

    #[Test]
    public function siteSettingIsReadOnTheRootPageOnly(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('menus');
        $property = static fn(string $setting): array => ['value' => new PropertyMapping('test', null, 'siteSetting', ['setting' => $setting])];
        $root = BackendUtility::getRecord('pages', 200);
        $other = BackendUtility::getRecord('pages', 221);
        self::assertIsArray($root);
        self::assertIsArray($other);

        self::assertSame(['value' => 204], $this->get(DataMapper::class)->map('pages', $root, $property('accessibility.signLanguage'), $site));
        self::assertSame([], $this->get(DataMapper::class)->map('pages', $other, $property('accessibility.signLanguage'), $site));
        self::assertSame([], $this->get(DataMapper::class)->map('pages', $root, $property('accessibility.missing'), $site));
    }

    #[Test]
    public function siteSettingIsReadOnTheTranslationOfTheRootPage(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('menus');
        $property = ['value' => new PropertyMapping('test', null, 'siteSetting', ['setting' => 'accessibility.signLanguage'])];
        $root = BackendUtility::getRecord('pages', 200);
        self::assertIsArray($root);
        $translation = ['uid' => 9200, 'pid' => 0, 'sys_language_uid' => 1, 'l10n_parent' => 200] + $root;
        $translatedChild = ['uid' => 9221, 'pid' => 200, 'sys_language_uid' => 1, 'l10n_parent' => 221] + $root;

        self::assertSame(['value' => 204], $this->get(DataMapper::class)->map('pages', $translation, $property, $site));
        self::assertSame([], $this->get(DataMapper::class)->map('pages', $translatedChild, $property, $site));
    }
}
