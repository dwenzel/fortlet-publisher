<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ConfiguredPageMapperTest extends FunctionalTestCase
{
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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/content-pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/content-elements.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/nested-content.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/links.csv');
    }

    private function derivedId(string $chain): string
    {
        return $this->get(FortletIdGenerator::class)->uuid5('6d2f8a41-3c5e-4b7a-9e12-7f0c4d9b2a63', $chain);
    }

    private function id(string $table, int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid('6d2f8a41-3c5e-4b7a-9e12-7f0c4d9b2a63', $table, $uid);
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    private function reasonFor(int $uid): string
    {
        try {
            $this->get(PageMapper::class)->map($uid);
        } catch (NotPublishable $e) {
            self::assertFalse($this->get(PageMapper::class)->isPublishable($uid));

            return $e->reason;
        }
        self::fail('Page ' . $uid . ' is expected not to be publishable');
    }

    #[Test]
    public function configuredPageTypeAndData(): void
    {
        $document = $this->get(PageMapper::class)->map(40)->document;

        self::assertSame('article', $document['type'] ?? null);
        self::assertSame(['teaser' => 'Welcome', 'updated' => '2027-03-01', 'kind' => 'standard', 'pageTitle' => ['headlineH1' => ['headline' => 'Start']]], $document['data'] ?? null);
        self::assertSame('', $document['slug'] ?? null, 'the structure is kept');
        self::assertTrue($document['isRoot'] ?? false);
    }

    #[Test]
    public function emptyPropertiesAreLeftOut(): void
    {
        self::assertSame(['teaser' => 'Latest news', 'kind' => 'standard', 'pageTitle' => ['headlineH1' => ['headline' => 'News']]], $this->get(PageMapper::class)->map(41)->document['data'] ?? null);
    }

    #[Test]
    public function pageTypeWithoutOwnMappingUsesTheDefault(): void
    {
        $document = $this->get(PageMapper::class)->map(42)->document;

        self::assertSame('page', $document['type'] ?? null);
        self::assertSame(['teaser' => 'An event'], $document['data'] ?? null);
    }

    #[Test]
    public function siteWithoutMappingFileKeepsTheStructureOnly(): void
    {
        $document = $this->get(PageMapper::class)->map(3)->document;

        self::assertArrayNotHasKey('type', $document);
        self::assertArrayNotHasKey('data', $document);
        self::assertArrayNotHasKey('slots', $document);
    }

    #[Test]
    public function pagesOfSitesWithUnusableMappingsAreNotPublishable(): void
    {
        self::assertSame('mappingInvalid', $this->reasonFor(50));
        self::assertSame('mappingNotFound', $this->reasonFor(60));
        self::assertSame('pageTypeNotMapped', $this->reasonFor(71));
        self::assertTrue($this->get(PageMapper::class)->isPublishable(70));
    }

    #[Test]
    public function invalidMappingNamesFileAndLocation(): void
    {
        try {
            $this->get(PageMapper::class)->map(50);
            self::fail('An invalid mapping file is expected to be reported');
        } catch (NotPublishable $e) {
            self::assertSame(
                ['EXT:fortlet_publisher/Tests/Functional/Fixtures/mapping/files/broken.yaml', 'pages.default.type'],
                array_slice($e->arguments, 0, 2),
            );
        }
    }

    #[Test]
    public function contentElementsBecomeItemsInTheSlotsOfTheirColumns(): void
    {
        $result = $this->get(PageMapper::class)->map(41);

        self::assertSame([
            'main' => [
                ['id' => $this->id('tt_content', 401), 'type' => 'text', 'name' => 'First', 'data' => ['headline' => 'First', 'body' => 'One']],
                ['id' => $this->id('tt_content', 412), 'type' => 'text', 'data' => ['body' => 'No header']],
                ['id' => $this->id('tt_content', 402), 'type' => 'text', 'name' => 'Second', 'data' => ['headline' => 'Second', 'body' => 'Two']],
            ],
            'aside' => [
                ['id' => $this->id('tt_content', 403), 'type' => 'text', 'name' => 'Aside', 'data' => ['headline' => 'Aside']],
            ],
        ], $result->document['slots'] ?? null);
    }

    #[Test]
    public function leftOutElementsAreCountedByReason(): void
    {
        $leftOut = $this->get(PageMapper::class)->map(41)->leftOut;
        ksort($leftOut);

        self::assertSame(['hidden' => 1, 'noSlot' => 1, 'restricted' => 1, 'scheduled' => 2, 'unmapped' => 1], $leftOut);
    }

    #[Test]
    public function pageWithoutContentHasEmptySlots(): void
    {
        $result = $this->get(PageMapper::class)->map(40);

        self::assertSame(['main' => [], 'aside' => []], $result->document['slots'] ?? null);
        self::assertSame([], $result->leftOut);
    }

    #[Test]
    public function stableIds(): void
    {
        self::assertSame(
            $this->get(PageMapper::class)->map(41)->document,
            $this->get(PageMapper::class)->map(41)->document,
        );
    }

    #[Test]
    public function nestedContentRelatedRecordsAndIncludedElements(): void
    {
        $result = $this->get(PageMapper::class)->map(43);
        $columns = [
            'left' => [['id' => $this->id('tt_content', 432), 'type' => 'text', 'name' => 'Left', 'data' => ['headline' => 'Left', 'body' => 'L']]],
            'right' => [['id' => $this->id('tt_content', 433), 'type' => 'text', 'name' => 'Right', 'data' => ['headline' => 'Right', 'body' => 'R']]],
        ];

        self::assertSame([
            ['id' => $this->id('tt_content', 431), 'type' => 'columns', 'name' => 'Columns', 'slots' => $columns],
            ['id' => $this->id('tt_content', 435), 'type' => 'accordion', 'name' => 'FAQ', 'slots' => ['panels' => [
                ['id' => $this->id('tx_fortlettest_panel', 2), 'type' => 'panel', 'name' => 'First', 'data' => ['title' => 'First', 'body' => 'A']],
                ['id' => $this->id('tx_fortlettest_panel', 1), 'type' => 'panel', 'name' => 'Second', 'data' => ['title' => 'Second', 'body' => 'B']],
            ]]],
            ['id' => $this->id('tt_content', 436), 'type' => 'contact', 'name' => 'Contacts', 'data' => ['people' => [
                ['name' => 'Bob'],
                ['name' => 'Ada', 'email' => 'ada@example.org'],
            ]]],
            [
                'id' => $this->derivedId('tt_content:437/tt_content:401'),
                'type' => 'text',
                'name' => 'First',
                'data' => ['headline' => 'First', 'body' => 'One'],
            ],
            ['id' => $this->derivedId('tt_content:437/tt_content:431'), 'type' => 'columns', 'name' => 'Columns', 'slots' => [
                'left' => [['id' => $this->derivedId('tt_content:437/tt_content:432'), 'type' => 'text', 'name' => 'Left', 'data' => ['headline' => 'Left', 'body' => 'L']]],
                'right' => [['id' => $this->derivedId('tt_content:437/tt_content:433'), 'type' => 'text', 'name' => 'Right', 'data' => ['headline' => 'Right', 'body' => 'R']]],
            ]],
        ], is_array($result->document['slots'] ?? null) ? ($result->document['slots']['main'] ?? null) : null);
        self::assertSame(['hidden' => 3], $result->leftOut, 'one hidden element in each include of the columns, one hidden panel');
    }

    #[Test]
    public function linksInRichTextAndLinkFields(): void
    {
        $slots = $this->get(PageMapper::class)->map(45)->document['slots'] ?? null;
        self::assertIsArray($slots);
        self::assertIsArray($slots['main']);
        [$links, $plain] = $slots['main'];
        self::assertIsArray($links);
        self::assertIsArray($plain);

        self::assertSame([
            'body' => '<p>See <a href="/news">news</a>, <a href="/nested">nested</a>, <a href="/nested">element</a>, <a href="/nested#top">top</a>, <a href="/landing">landing</a>, '
                . '<a href="/">home</a>, <a href="https://www.example.org/about/team">team</a>, '
                . '<a href="https://content.example.org/fileadmin/doc.pdf">doc</a>, '
                . '<a href="https://example.com/x?a=1&amp;b=2" target="_blank">ext</a>, <a href="mailto:a@example.org">mail</a>, '
                . '<a href="tel:+491234">call</a>, gone <b>page</b>, rec und Ümlaut.</p>',
            'more' => '/news',
        ], $links['data'] ?? null);
        self::assertSame(['body' => '<p>No links here.</p>'], $plain['data'] ?? null);
    }

    #[Test]
    public function valuesFromATableAndPresenceFlags(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/shaped.csv');

        $slots = $this->get(PageMapper::class)->map(48)->document['slots'] ?? null;
        self::assertIsArray($slots);
        $items = $slots['main'] ?? null;

        self::assertSame([
            ['id' => $this->id('tt_content', 481), 'type' => 'shaped', 'name' => 'Right', 'data' => ['modifier' => 'right', 'contentText' => true]],
            ['id' => $this->id('tt_content', 482), 'type' => 'shaped', 'name' => 'Unknown', 'data' => ['modifier' => 'above', 'contentText' => false]],
        ], $items);
    }

    #[Test]
    public function shortcutIsSentWithoutTypeDataSlotsOrItsContent(): void
    {
        $pool = $this->get(ConnectionPool::class);
        $pool->getConnectionForTable('pages')->insert('pages', ['uid' => 49, 'pid' => 40, 'title' => 'Archive', 'slug' => '/archive', 'doktype' => 4, 'shortcut' => 41, 'shortcut_mode' => 0, 'abstract' => 'Old news', 'perms_everybody' => 1]);
        $pool->getConnectionForTable('tt_content')->insert('tt_content', ['uid' => 491, 'pid' => 49, 'colPos' => 0, 'CType' => 'text', 'header' => 'Kept on the shortcut', 'bodytext' => 'Not shown']);

        $page = $this->get(PageMapper::class)->map(49);

        self::assertSame(['page' => $this->id('pages', 41)], $page->document['redirect']);
        self::assertArrayNotHasKey('type', $page->document);
        self::assertArrayNotHasKey('data', $page->document);
        self::assertArrayNotHasKey('slots', $page->document);
        self::assertSame([], $page->items);
        self::assertSame([], $page->leftOut);
    }

    #[Test]
    public function shortcutNeedsNoMappingForItsPageType(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->insert('pages', ['uid' => 79, 'pid' => 70, 'title' => 'Shortcut', 'slug' => '/shortcut', 'doktype' => 4, 'shortcut_mode' => 1, 'perms_everybody' => 1]);

        self::assertNull($this->get(PageMapper::class)->refusal(79)?->reason);
        self::assertSame(['firstChild' => true], $this->get(PageMapper::class)->map(79)->document['redirect']);
    }
}
