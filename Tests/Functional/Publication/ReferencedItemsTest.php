<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Publication;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\ItemDocument;
use Dwenzel\FortletPublisher\Mapping\PageDocument;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Publication\ReferencedItems;
use Dwenzel\FortletPublisher\Publication\SourcedEntry;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ReferencedItemsTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    private Target $preview;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preview = new Target('main', 'preview', 'Preview', 'https://preview.example.org', 'k1');
    }

    private static function item(int $uid, string $email): ItemDocument
    {
        $id = sprintf('00000000-0000-5000-8000-%012d', $uid);

        return new ItemDocument(
            new RecordReference('tx_people', $uid),
            'main',
            $id,
            ['id' => $id, 'type' => 'person', 'data' => ['email' => $email]],
        );
    }

    private static function page(ItemDocument ...$items): PageDocument
    {
        return new PageDocument(new RecordReference('pages', 1), 'main', 'page-id', ['type' => 'page'], [], items: array_values($items));
    }

    private function published(ItemDocument $item): void
    {
        $this->get(PublicationRepository::class)->recordSuccess(
            $item->source,
            $this->preview,
            $item->fortletId,
            PublicationKind::Item,
            $this->get(CanonicalJson::class)->checksum($item->document),
            new \DateTimeImmutable('2026-12-01 10:00'),
        );
    }

    /**
     * @param list<SourcedEntry> $entries
     * @return list<int>
     */
    private static function uids(array $entries): array
    {
        return array_map(static fn(SourcedEntry $entry): int => $entry->source->uid, $entries);
    }

    #[Test]
    public function itemsNeverPublishedAreDueAndMissing(): void
    {
        $due = $this->get(ReferencedItems::class)->due($this->preview, self::page(self::item(1, 'a@example.org')));

        self::assertSame([1], self::uids($due->entries));
        self::assertTrue($due->missing);
        self::assertSame(['publish', 'item'], [$due->entries[0]->entry->action, $due->entries[0]->entry->kind]);
        self::assertSame([sprintf('00000000-0000-5000-8000-%012d', 1) => true], $due->planned);
    }

    #[Test]
    public function unchangedItemsAreNotDueAndChangedOnesAre(): void
    {
        $this->published(self::item(1, 'a@example.org'));
        $this->published(self::item(2, 'b@example.org'));

        $due = $this->get(ReferencedItems::class)->due($this->preview, self::page(self::item(1, 'a@example.org'), self::item(2, 'new@example.org')));

        self::assertSame([2], self::uids($due->entries));
        self::assertFalse($due->missing);
    }

    #[Test]
    public function itemsWithAFailureAreDue(): void
    {
        $item = self::item(1, 'a@example.org');
        $this->published($item);
        $this->get(PublicationRepository::class)->recordFailure($item->source, $this->preview, $item->fortletId, PublicationKind::Item, Outcome::failed(null, 'down'), new \DateTimeImmutable());

        $due = $this->get(ReferencedItems::class)->due($this->preview, self::page($item));

        self::assertSame([1], self::uids($due->entries));
        self::assertFalse($due->missing);
    }

    #[Test]
    public function plannedItemsAreLeftOutButKeepTheirAbsence(): void
    {
        $first = self::item(1, 'a@example.org');
        $second = self::item(2, 'b@example.org');
        $this->published($second);

        $due = $this->get(ReferencedItems::class)->due(
            $this->preview,
            self::page($first, self::item(2, 'new@example.org')),
            [$first->fortletId => true, $second->fortletId => false],
        );

        self::assertSame([], $due->entries);
        self::assertTrue($due->missing, 'the page refers to an item the target did not hold');
    }

    #[Test]
    public function pagesWithoutItemsHaveNothingDue(): void
    {
        $due = $this->get(ReferencedItems::class)->due($this->preview, self::page());

        self::assertSame([], $due->entries);
        self::assertFalse($due->missing);
    }
}
