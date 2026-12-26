<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Converter\ConverterRegistry;
use Dwenzel\FortletPublisher\Mapping\DataMapper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The built-in converters that read the site, language files or other content elements.
 */
final class GenericConvertersTest extends FunctionalTestCase
{
    private const NAMESPACE = '5c2e8a14-7b3d-4e6f-9a01-2d4c6e8f0a1b';
    private const LABELS = 'LLL:EXT:fortlet_test/Resources/Private/Language/kinds.xlf:';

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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/generic.csv');
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $options
     */
    private function value(string $table, array $record, string $converter, array $options = [], ?string $field = null): mixed
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('generic');
        $property = new PropertyMapping('value', $field, $converter, $options);

        return $this->get(DataMapper::class)->map($table, $record, ['value' => $property], $site)['value'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function record(string $table, int $uid): array
    {
        return BackendUtility::getRecord($table, $uid) ?? [];
    }

    #[Test]
    public function labelByTheValueOfTheField(): void
    {
        $options = ['key' => self::LABELS . 'kind.%s'];

        self::assertSame('Vortrag', $this->value('tt_content', ['kind' => 'talk', 'sys_language_uid' => 0], 'label', $options, 'kind'));
        self::assertSame('Talk', $this->value('tt_content', ['kind' => 'talk', 'sys_language_uid' => 1], 'label', $options, 'kind'));
        self::assertNull($this->value('tt_content', ['kind' => 'workshop', 'sys_language_uid' => 0], 'label', $options, 'kind'), 'no such label');
    }

    #[Test]
    public function defaultLabelForAnEmptyField(): void
    {
        $options = ['default' => self::LABELS . 'more'];

        self::assertSame('Mehr', $this->value('tt_content', ['link_label' => '', 'sys_language_uid' => 0], 'label', $options, 'link_label'));
        self::assertSame('Read on', $this->value('tt_content', ['link_label' => 'Read on', 'sys_language_uid' => 0], 'label', $options, 'link_label'));
    }

    #[Test]
    public function pathOfThePageOfTheRecord(): void
    {
        self::assertSame('/team', $this->value('pages', self::record('pages', 961), 'pagePath'));
        self::assertSame('/team', $this->value('tt_content', self::record('tt_content', 9701), 'pagePath'));
        self::assertSame('/en/our-team', $this->value('tt_content', self::record('tt_content', 9711), 'pagePath'), 'in the language of the record');
    }

    #[Test]
    public function pathOfTheRootPageOrOfAPageNamedByASiteSetting(): void
    {
        self::assertSame('/', $this->value('tt_content', self::record('tt_content', 9701), 'pagePath', ['page' => 'siteRoot']));
        self::assertSame('/suche', $this->value('tt_content', self::record('tt_content', 9701), 'pagePath', ['setting' => 'search.pageId']));
        self::assertSame('/en/search', $this->value('tt_content', self::record('tt_content', 9711), 'pagePath', ['setting' => 'search.pageId']));
        self::assertNull($this->value('tt_content', self::record('tt_content', 9701), 'pagePath', ['setting' => 'search.missing']));
    }

    #[Test]
    public function idOfTheRecordASiteSettingNames(): void
    {
        $id = $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, 'pages', 963);

        self::assertSame($id, $this->value('tt_content', self::record('tt_content', 9701), 'siteSettingId', ['setting' => 'events.storagePages', 'table' => 'pages']), 'the first entry of a list');
        self::assertSame($id, $this->value('pages', self::record('pages', 962), 'siteSettingId', ['setting' => 'events.storagePages', 'table' => 'pages']), 'for every record of the site');
        self::assertNull($this->value('tt_content', self::record('tt_content', 9701), 'siteSettingId', ['setting' => 'archive.pageId', 'table' => 'pages']), 'a hidden page');
        self::assertNull($this->value('tt_content', self::record('tt_content', 9701), 'siteSettingId', ['setting' => 'search.missing', 'table' => 'pages']));
    }

    #[Test]
    public function sectionMenuLinksTheElementsOfThePage(): void
    {
        self::assertSame(
            [
                ['url' => '#c9701', 'label' => 'Intro'],
                ['url' => '#c9702', 'label' => 'Team'],
                ['url' => '#c9705', 'label' => 'Inside'],
                ['url' => '#c9706', 'label' => 'Everywhere'],
            ],
            $this->value('tt_content', self::record('tt_content', 9704), 'sectionMenu'),
        );
    }

    #[Test]
    public function sectionMenuWithTitleFieldsAndAnExcludeField(): void
    {
        self::assertSame(
            [
                ['url' => '#c9701', 'label' => 'Intro'],
                ['url' => '#c9702', 'label' => 'Our team'],
                ['url' => '#c9706', 'label' => 'Everywhere'],
            ],
            $this->value('tt_content', self::record('tt_content', 9704), 'sectionMenu', ['titleFields' => ['subheader', 'header'], 'excludeField' => 'tx_test_hide_text']),
        );
    }

    #[Test]
    public function sectionMenuOfATranslationListsTheTranslatedElements(): void
    {
        self::assertSame(
            [
                ['url' => '#c9701', 'label' => 'Introduction'],
                ['url' => '#c9706', 'label' => 'Everywhere'],
            ],
            $this->value('tt_content', self::record('tt_content', 9714), 'sectionMenu', ['excludeField' => 'tx_test_hide_text']),
        );
    }

    #[Test]
    public function sectionMenuReportsFieldsTheTableDoesNotHave(): void
    {
        $registry = $this->get(ConverterRegistry::class);
        $property = new PropertyMapping('links', null, 'sectionMenu', ['titleFields' => ['menu_title', 'header'], 'excludeField' => 'container']);

        self::assertSame(
            ['the table tt_content has no field "menu_title"', 'the table tt_content has no field "container"'],
            $registry->get('sectionMenu')->validate($property, $registry),
        );
    }

    #[Test]
    public function converterOfTheInstallationReplacesTheBuiltInOneWithItsName(): void
    {
        self::assertSame('own: <b>', $this->value('tt_content', ['header' => '<b>'], 'htmlText', [], 'header'));
    }
}
