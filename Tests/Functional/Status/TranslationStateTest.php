<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Status;

use Dwenzel\FortletPublisher\Publication\Publication;
use Dwenzel\FortletPublisher\Scheduling\DueSelector;
use Dwenzel\FortletPublisher\Status\PageStateResolver;
use Dwenzel\FortletPublisher\Status\TargetState;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Status and scheduled runs of page translations.
 */
final class TranslationStateTest extends FunctionalTestCase
{
    private const PUBLISHED_AT = 1776254400;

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
        foreach (['pages', 'tt_content'] as $table) {
            $this->getConnectionPool()->getConnectionForTable($table)->update($table, ['tstamp' => self::PUBLISHED_AT - 100], ['deleted' => 0]);
        }
        foreach ([[9021, 1], [902, 0]] as [$uid, $language]) {
            $this->getConnectionPool()->getConnectionForTable('tx_fortletpublisher_publication')->insert('tx_fortletpublisher_publication', [
                'source_table' => 'pages',
                'source_uid' => $uid,
                'source_language' => $language,
                'site' => 'translations',
                'target' => 'preview',
                'fortlet_id' => sprintf('00000000-0000-5000-8000-%012d', $uid),
                'kind' => 'page',
                'published_at' => self::PUBLISHED_AT,
                'checksum' => 'x',
            ]);
        }
    }

    /**
     * @param array<string, int> $values
     */
    private function touch(string $table, int $uid, array $values = []): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->update($table, ['tstamp' => self::PUBLISHED_AT + 100, ...$values], ['uid' => $uid]);
    }

    private function state(int $uid): TargetState
    {
        $states = $this->get(PageStateResolver::class)->forPages([$uid])[$uid] ?? [];
        self::assertCount(1, $states);

        return $states[0]->state;
    }

    #[Test]
    public function translationIsPublishedUntilItChanges(): void
    {
        self::assertSame(TargetState::Published, $this->state(9021));
    }

    #[Test]
    public function translationIsEditedWhenItsDefaultPageChanges(): void
    {
        $this->touch('pages', 902);

        self::assertSame(TargetState::Edited, $this->state(9021));
    }

    #[Test]
    public function translationIsEditedWhenContentInItsLanguageChanges(): void
    {
        $this->touch('tt_content', 1013);

        self::assertSame(TargetState::Edited, $this->state(9021));
        self::assertSame(TargetState::Published, $this->state(902), 'the default page shows other elements');
    }

    #[Test]
    public function translationKeepsItsStateWhenContentOfAnotherLanguageChanges(): void
    {
        $this->touch('tt_content', 1002);

        self::assertSame(TargetState::Published, $this->state(9021));
        self::assertSame(TargetState::Edited, $this->state(902));
    }

    /**
     * @return list<int>
     */
    private function dueByPageTimes(int $from, int $to): array
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('translations');
        $work = $this->get(DueSelector::class)->select($site, 'preview', $from, $to);

        return array_map(static fn(Publication $publication): int => $publication->source->uid, $work->byPageTimes);
    }

    #[Test]
    public function endTimeOfTheDefaultPageReachesTheTranslation(): void
    {
        $this->touch('pages', 902, ['endtime' => self::PUBLISHED_AT + 50]);

        self::assertSame([9021, 902], $this->dueByPageTimes(self::PUBLISHED_AT, self::PUBLISHED_AT + 60));
    }

    #[Test]
    public function endTimeOfTheTranslationReachesTheTranslationOnly(): void
    {
        $this->touch('pages', 9021, ['endtime' => self::PUBLISHED_AT + 50]);

        self::assertSame([9021], $this->dueByPageTimes(self::PUBLISHED_AT, self::PUBLISHED_AT + 60));
    }
}
