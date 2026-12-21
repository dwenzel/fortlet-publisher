<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\ItemDocument;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class IndependentItemsMappingTest extends FunctionalTestCase
{
    private const NAMESPACE = '2b7e4c91-5d3a-4f08-8c6e-1a9f3d7b5e24';

    protected array $testExtensionsToLoad = [
        'dwenzel/fortlet-publisher',
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Extensions/fortlet_test',
    ];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Files/images/' => 'fileadmin/images/',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/items.csv');
    }

    private static function id(string $table, int $uid): string
    {
        return (new FortletIdGenerator())->forUid(self::NAMESPACE, $table, $uid);
    }

    /**
     * @return array{ref: string}
     */
    private static function ref(int $contact): array
    {
        return ['ref' => self::id('tx_fortlettest_contact', $contact)];
    }

    /**
     * @param array<string, mixed> $document
     */
    private static function path(array $document, string|int ...$keys): mixed
    {
        $value = $document;
        foreach ($keys as $key) {
            $value = is_array($value) ? ($value[$key] ?? null) : null;
        }

        return $value;
    }

    /**
     * @param list<ItemDocument> $items
     * @return list<string>
     */
    private static function names(array $items): array
    {
        return array_map(static fn(ItemDocument $item): string => is_string($item->document['name'] ?? null) ? $item->document['name'] : '', $items);
    }

    #[Test]
    public function slotsReferToTheItemsOfRelatedRecords(): void
    {
        $page = $this->get(PageMapper::class)->map(601);

        self::assertSame([
            [
                'id' => self::id('tt_content', 6010),
                'type' => 'contact-list',
                'name' => 'Our team',
                'data' => ['headline' => 'Our team'],
                'slots' => ['people' => [self::ref(12), self::ref(11)]],
            ],
            [
                'id' => self::id('tt_content', 6011),
                'type' => 'mixed',
                'name' => 'Mixed',
                'slots' => ['entries' => [self::ref(11)]],
            ],
        ], self::path($page->document, 'slots', 'main'));
        self::assertSame(['hidden' => 1, 'unmapped' => 1], $page->leftOut);
        self::assertSame(['Grace', 'Ada'], self::names($page->items), 'each record once, in the order of its first reference');
        self::assertSame(self::id('tx_fortlettest_contact', 12), $page->items[0]->fortletId);
        self::assertSame(['name' => 'Grace', 'email' => 'grace@example.org'], $page->items[0]->document['data'] ?? null);
    }

    #[Test]
    public function referencesInIncludedElementsUseTheIdsOfTheRecords(): void
    {
        $page = $this->get(PageMapper::class)->map(602);

        self::assertSame([self::ref(11)], self::path($page->document, 'slots', 'main', 0, 'slots', 'people'));
        $included = self::path($page->document, 'slots', 'main', 1, 'id');
        self::assertIsString($included);
        self::assertNotSame(self::id('tt_content', 6010), $included, 'the included element has an id of its own');
        self::assertSame([self::ref(12), self::ref(11)], self::path($page->document, 'slots', 'main', 1, 'slots', 'people'));
        self::assertSame(['Ada', 'Grace'], self::names($page->items));
    }

    #[Test]
    public function filesOfItemsAreNotThePages(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/images.csv');

        $page = $this->get(PageMapper::class)->map(282);

        // the page itself uses the same file as its logo; the contact's photo field is not the page's
        self::assertNotContains(['tx_fortlettest_contact', 1, 'photo'], $page->files->fields);
        self::assertCount(1, $page->items);
        self::assertSame([3], $page->items[0]->files->files);
        self::assertSame([['tx_fortlettest_contact', 1, 'photo']], $page->items[0]->files->fields);
    }

    #[Test]
    public function pagesWithoutIndependentSlotsHaveNoItems(): void
    {
        self::assertSame([], $this->get(PageMapper::class)->map(600)->items);
    }
}
