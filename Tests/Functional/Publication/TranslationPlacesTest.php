<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Publication;

use Dwenzel\FortletPublisher\Publication\TranslationPlaces;
use Dwenzel\FortletPublisher\Status\PageStateResolver;
use Dwenzel\FortletPublisher\Status\TargetState;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Published translations whose place changes are queued when pages are saved.
 */
final class TranslationPlacesTest extends FunctionalTestCase
{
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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/translations.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    private function published(int $uid, int $language): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_fortletpublisher_publication')->insert('tx_fortletpublisher_publication', [
            'source_table' => 'pages',
            'source_uid' => $uid,
            'source_language' => $language,
            'site' => 'translations',
            'target' => 'preview',
            'fortlet_id' => sprintf('00000000-0000-5000-8000-%012d', $uid),
            'kind' => 'page',
            'published_at' => time() - 100,
            'checksum' => 'x',
        ]);
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     * @param array<string, array<int, array<string, mixed>>> $commands
     */
    private function dataHandler(array $data, array $commands = []): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start($data, $commands);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog);
    }

    /**
     * @return list<array{page: int, target: string, reason: string}>
     */
    private function queued(): array
    {
        $rows = $this->getConnectionPool()->getConnectionForTable('tx_fortletpublisher_job_entry')
            ->select(['page', 'target', 'reason'], 'tx_fortletpublisher_job_entry', ['state' => 'queued'])
            ->fetchAllAssociative();

        return array_map(static fn(array $row): array => [
            'page' => is_numeric($row['page']) ? (int)$row['page'] : 0,
            'target' => is_string($row['target']) ? $row['target'] : '',
            'reason' => is_string($row['reason']) ? $row['reason'] : '',
        ], $rows);
    }

    private function state(int $uid): TargetState
    {
        $states = $this->get(PageStateResolver::class)->forPages([$uid])[$uid] ?? [];
        self::assertCount(1, $states);

        return $states[0]->state;
    }

    #[Test]
    public function translationBelowAnAncestorTranslatedLaterIsQueuedAndShownEdited(): void
    {
        $this->published(9041, 1);
        self::assertSame(TargetState::Published, $this->state(9041));

        $this->dataHandler(['pages' => ['NEW1' => [
            'pid' => 900, 'title' => 'Infocenter', 'slug' => '/infocenter', 'sys_language_uid' => 1, 'l10n_parent' => 903, 'hidden' => 0,
        ]]]);

        self::assertSame([['page' => 9041, 'target' => 'preview', 'reason' => 'moved']], $this->queued());
        self::assertSame(TargetState::Edited, $this->state(9041));
    }

    #[Test]
    public function translationBelowAHiddenAncestorTranslationIsQueued(): void
    {
        $this->published(9021, 1);

        $this->dataHandler(['pages' => [9011 => ['hidden' => 1]]]);

        self::assertSame([['page' => 9021, 'target' => 'preview', 'reason' => 'moved']], $this->queued());
    }

    #[Test]
    public function translationThatCannotBePublishedAnyMoreIsNotQueued(): void
    {
        $this->published(9021, 1);

        $this->dataHandler(['pages' => [901 => ['hidden' => 1], 9011 => ['hidden' => 1]]]);

        self::assertSame([], $this->queued());
    }

    #[Test]
    public function changesThatKeepThePlacesQueueNothing(): void
    {
        $this->published(9021, 1);
        $this->published(9011, 1);

        $this->dataHandler(['pages' => [9011 => ['title' => 'About us'], 902 => ['title' => 'Mannschaft']]]);

        self::assertSame([], $this->queued());
    }

    #[Test]
    public function startTimeOfAnAncestorTranslationReachedSinceAnEarlierTimeQueuesTheTranslationsBelow(): void
    {
        $start = time() - 60;
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['starttime' => $start], ['uid' => 9011]);
        $this->published(9021, 1);
        $places = $this->get(TranslationPlaces::class);

        $before = $places->snapshot(901, $start - 60);
        self::assertSame(9001, $before[9021] ?? null, 'below the start page before "About" starts');

        self::assertSame([9021], $places->queueMoved(901, $before, 0));
        self::assertSame([['page' => 9021, 'target' => 'preview', 'reason' => 'moved']], $this->queued());
    }
}
