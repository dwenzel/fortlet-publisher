<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\ItemMapper;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ItemMapperTest extends FunctionalTestCase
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

    private function id(string $table, int $uid, string $namespace = self::NAMESPACE): string
    {
        return (new FortletIdGenerator())->forUid($namespace, $table, $uid);
    }

    /**
     * @param array<string, mixed> $document
     */
    private static function path(array $document, string ...$keys): mixed
    {
        $value = $document;
        foreach ($keys as $key) {
            $value = is_array($value) ? ($value[$key] ?? null) : null;
        }

        return $value;
    }

    private function refusal(string $table, int $uid): NotPublishable
    {
        try {
            $this->get(ItemMapper::class)->map($table, $uid);
        } catch (NotPublishable $e) {
            return $e;
        }
        self::fail('The record is expected not to be publishable');
    }

    #[Test]
    public function recordIsMappedToItsItem(): void
    {
        $item = $this->get(ItemMapper::class)->map('tx_fortlettest_contact', 11);

        self::assertSame(['tx_fortlettest_contact', 11], [$item->source->table, $item->source->uid]);
        self::assertSame('items', $item->siteIdentifier);
        self::assertSame($this->id('tx_fortlettest_contact', 11), $item->fortletId);
        self::assertSame([
            'id' => $this->id('tx_fortlettest_contact', 11),
            'type' => 'person',
            'name' => 'Ada',
            'data' => ['name' => 'Ada', 'email' => 'ada@example.org'],
        ], $item->document);
        self::assertTrue($item->files->isEmpty());
    }

    #[Test]
    public function slotsOfTheItemEmbedRelatedRecords(): void
    {
        $item = $this->get(ItemMapper::class)->map('tt_content', 6090);

        self::assertSame('block', $item->document['type']);
        self::assertSame([
            ['id' => $this->id('tx_fortlettest_panel', 61), 'type' => 'panel', 'name' => 'One', 'data' => ['title' => 'One']],
            ['id' => $this->id('tx_fortlettest_panel', 62), 'type' => 'panel', 'name' => 'Two', 'data' => ['title' => 'Two']],
        ], self::path($item->document, 'slots', 'panels'));
    }

    #[Test]
    public function filesOfTheItemAreCollectedForIt(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/images.csv');
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('images')->get('preview');

        $item = $this->get(ItemMapper::class)->map('tx_fortlettest_contact', 1, $target);

        self::assertSame('images', $item->siteIdentifier);
        self::assertSame(['file' => 'hall.jpg'], self::path($item->document, 'data', 'photo'));
        self::assertSame([3], $item->files->files);
        self::assertSame([['tx_fortlettest_contact', 1, 'photo']], $item->files->fields);
    }

    #[Test]
    public function recordsThatCannotBePublished(): void
    {
        self::assertSame('record.hidden', $this->refusal('tx_fortlettest_contact', 13)->reason);
        self::assertSame('recordNotFound', $this->refusal('tx_fortlettest_contact', 99)->reason);
        self::assertSame('recordNotFound', $this->refusal('tx_missing', 1)->reason);
        self::assertSame('recordNotMapped', $this->refusal('tx_fortlettest_panel', 61)->reason);
    }
}
