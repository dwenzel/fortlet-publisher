<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\DataMapper;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageSelectionsTest extends FunctionalTestCase
{
    private const NAMESPACE = '2b7c9e14-5a3d-4f61-8c02-9d4e7a1b3f58';

    protected array $testExtensionsToLoad = [
        'dwenzel/fortlet-publisher',
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Extensions/fortlet_test',
    ];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    private string $timezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/lists.csv');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    private function id(string $table, int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, $table, $uid);
    }

    /**
     * @param array<string, mixed> $record
     */
    private function convert(string $table, array $record, PropertyMapping $property): mixed
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('lists');

        return $this->get(DataMapper::class)->map($table, $record, ['value' => $property], $site)['value'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    private function page(int $uid): array
    {
        return BackendUtility::getRecord('pages', $uid) ?? [];
    }

    #[Test]
    public function categoriesOfAPageWithoutHiddenOnes(): void
    {
        self::assertSame(
            [$this->id('sys_category', 4)],
            $this->convert('pages', $this->page(701), new PropertyMapping('categories', 'categories', 'ids')),
        );
    }

    #[Test]
    public function translatedCategoryGivesTheIdOfItsDefaultLanguageRecord(): void
    {
        self::assertSame(
            [$this->id('sys_category', 4)],
            $this->convert('pages', $this->page(702), new PropertyMapping('categories', 'categories', 'ids')),
        );
    }

    #[Test]
    public function uidsOfATableInTheirOrder(): void
    {
        self::assertSame(
            [$this->id('sys_category', 10), $this->id('sys_category', 4)],
            $this->convert('tt_content', ['list' => '10, 4,9,11,14,99'], new PropertyMapping('categories', 'list', 'ids', ['table' => 'sys_category'])),
            'hidden, deleted and missing records are left out, a translation and its original give one id',
        );
    }

    #[Test]
    public function uidsOfAMultiTableField(): void
    {
        self::assertSame(
            [$this->id('pages', 701), $this->id('pages', 703)],
            $this->convert('tt_content', ['list' => 'pages_701,pages_703'], new PropertyMapping('pages', 'list', 'ids', ['table' => 'pages'])),
        );
    }

    #[Test]
    public function firstRecord(): void
    {
        self::assertSame(
            $this->id('pages', 703),
            $this->convert('tt_content', ['start' => '704,703,701'], new PropertyMapping('start', 'start', 'id', ['table' => 'pages'])),
            'the hidden page 704 is left out',
        );
    }

    #[Test]
    public function folderAndSpacerGiveTheIdOfThePageAbove(): void
    {
        self::assertSame(
            [$this->id('pages', 703), $this->id('pages', 700)],
            $this->convert('tt_content', ['list' => '708,707,709'], new PropertyMapping('pages', 'list', 'ids', ['table' => 'pages'])),
            'the spacer 708 in the hidden folder 707 and that folder give the page 703, the folder 709 the root page',
        );
    }

    #[Test]
    public function teaserListFromItsFlexForm(): void
    {
        $slots = $this->get(PageMapper::class)->map(703)->document['slots'] ?? null;

        self::assertSame([
            'main' => [
                [
                    'id' => $this->id('tt_content', 7031),
                    'type' => 'teaser-list',
                    'name' => 'Latest',
                    'data' => [
                        'headline' => 'Latest',
                        'hide' => ['picture', 'eventDate', 'text'],
                        'entries' => [
                            'pick' => 'pages',
                            'type' => ['event', 'news'],
                            'filter' => [['property' => 'categories', 'in' => [$this->id('sys_category', 10), $this->id('sys_category', 4)]]],
                            'order' => [['property' => 'sortDate', 'direction' => 'desc']],
                            'limit' => 3,
                            'below' => $this->id('pages', 701),
                        ],
                    ],
                ],
                [
                    'id' => $this->id('tt_content', 7032),
                    'type' => 'teaser-list',
                    'name' => 'All',
                    'data' => [
                        'headline' => 'All',
                        'entries' => [
                            'pick' => 'pages',
                            'type' => ['news', 'event'],
                            'order' => [['property' => 'sortDate', 'direction' => 'desc']],
                            'limit' => 6,
                        ],
                    ],
                ],
            ],
        ], $slots);
    }

    #[Test]
    public function noRecordLeavesThePropertyOut(): void
    {
        self::assertNull($this->convert('pages', $this->page(703), new PropertyMapping('categories', 'categories', 'ids')));
        self::assertNull($this->convert('tt_content', ['start' => ''], new PropertyMapping('start', 'start', 'id', ['table' => 'pages'])));
        self::assertNull($this->convert('tt_content', ['start' => '9'], new PropertyMapping('start', 'start', 'id', ['table' => 'sys_category'])));
    }

    #[Test]
    public function datesWithTimesFromTwoFields(): void
    {
        $event = function (int $page): mixed {
            $data = $this->get(PageMapper::class)->map($page)->document['data'] ?? null;

            return is_array($data) ? $data['event'] ?? null : null;
        };

        self::assertSame(
            ['startTime' => '2027-03-12T10:00:00+01:00', 'endTime' => '2027-03-12T12:00:00+01:00'],
            $event(705),
            'without an end date, the end time is on the start date',
        );
        self::assertSame(
            ['endTime' => '2027-03-13T10:30:00+01:00'],
            $event(706),
            'a start time of 0 is not set',
        );
        self::assertNull($event(703), 'no dates leave the object out');
    }

    #[Test]
    public function pickedPagesOfATranslatedElementInAStrictLanguage(): void
    {
        $picked = new PropertyMapping('picked', 'pages', 'ids', ['translated' => true]);

        self::assertSame(
            [$this->id('pages', 702), $this->id('pages', 7051)],
            $this->convert('tt_content', ['pages' => '701,705,706', 'sys_language_uid' => 1], $picked),
            'German is strict: the workshop has no German translation and is left out',
        );
    }

    #[Test]
    public function pickedPagesOfATranslatedElementWithFallback(): void
    {
        $picked = new PropertyMapping('picked', 'pages', 'ids', ['translated' => true]);

        self::assertSame(
            [$this->id('pages', 701), $this->id('pages', 705), $this->id('pages', 7061)],
            $this->convert('tt_content', ['pages' => '701,705,706', 'sys_language_uid' => 2], $picked),
            'French falls back to the default language: 701 has no French page, the French 705 is hidden',
        );
    }

    #[Test]
    public function pickedPagesInTheDefaultLanguage(): void
    {
        self::assertSame(
            [$this->id('pages', 705), $this->id('pages', 701)],
            $this->convert('tt_content', ['pages' => '705,701', 'sys_language_uid' => 0], new PropertyMapping('picked', 'pages', 'ids', ['translated' => true])),
        );
        self::assertSame(
            [$this->id('pages', 701), $this->id('pages', 705)],
            $this->convert('tt_content', ['pages' => '701,705', 'sys_language_uid' => 1], new PropertyMapping('picked', 'pages', 'ids')),
            'without the option, the ids of the default language',
        );
    }
}
