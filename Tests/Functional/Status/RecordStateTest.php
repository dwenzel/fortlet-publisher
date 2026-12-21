<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Status;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\ItemMapper;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Status\PageStateResolver;
use Dwenzel\FortletPublisher\Status\RecordStateResolver;
use Dwenzel\FortletPublisher\Status\TargetState;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The state of the item of a record per target.
 */
final class RecordStateTest extends FunctionalTestCase
{
    private const TABLE = 'tx_fortlettest_contact';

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

    private int $publishedAt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/images.csv');
        $this->publishedAt = time() - 3600;
        $this->update(self::TABLE, 1, ['tstamp' => $this->publishedAt - 60]);
    }

    private function target(): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('images')->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    private function publish(): void
    {
        $item = $this->get(ItemMapper::class)->map(self::TABLE, 1, $this->target());
        $this->get(PublicationRepository::class)->recordSuccess(
            $item->source,
            $this->target(),
            $item->fortletId,
            PublicationKind::Item,
            'sent',
            new \DateTimeImmutable('@' . $this->publishedAt),
            $item->files,
        );
    }

    private function state(): ?TargetState
    {
        $states = $this->get(RecordStateResolver::class)->forRecords(self::TABLE, [1])[1] ?? [];

        return $states === [] ? null : $states[0]->state;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function update(string $table, int $uid, array $values): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->update($table, $values, ['uid' => $uid]);
    }

    #[Test]
    public function aRecordWithoutPublicationHasNoState(): void
    {
        self::assertNull($this->state());
    }

    #[Test]
    public function anUnchangedRecordIsPublished(): void
    {
        $this->publish();

        self::assertSame(TargetState::Published, $this->state());
    }

    #[Test]
    public function aRecordSavedAfterItsPublicationIsEdited(): void
    {
        $this->publish();
        $this->update(self::TABLE, 1, ['tstamp' => time()]);

        self::assertSame(TargetState::Edited, $this->state());
    }

    #[Test]
    public function aChangedFileOfItsItemMakesItEdited(): void
    {
        $this->publish();
        $this->update('sys_file_metadata', 3, ['tstamp' => time(), 'alternative' => 'Main hall']);

        self::assertSame(TargetState::Edited, $this->state());
    }

    #[Test]
    public function aFailedAttemptIsFailed(): void
    {
        $this->publish();
        $item = $this->get(ItemMapper::class)->map(self::TABLE, 1, $this->target());
        $this->get(PublicationRepository::class)->recordFailure($item->source, $this->target(), $item->fortletId, PublicationKind::Item, Outcome::failed(null, 'down'), new \DateTimeImmutable());

        self::assertSame(TargetState::Failed, $this->state());
    }

    #[Test]
    public function editsOfTheRecordDoNotChangeTheStateOfPagesReferringToIt(): void
    {
        $page = $this->get(PageMapper::class)->map(282, $this->target());
        $this->get(PublicationRepository::class)->recordSuccess($page->source, $this->target(), $page->fortletId, PublicationKind::Page, 'sent', new \DateTimeImmutable('@' . $this->publishedAt), $page->files);
        $this->update('pages', 282, ['tstamp' => $this->publishedAt - 60]);
        $this->update('tt_content', 2820, ['tstamp' => $this->publishedAt - 60]);
        $this->update(self::TABLE, 1, ['tstamp' => time()]);

        $states = $this->get(PageStateResolver::class)->forPages([282])[282] ?? [];

        self::assertCount(1, $states);
        self::assertSame(TargetState::Published, $states[0]->state);
    }
}
