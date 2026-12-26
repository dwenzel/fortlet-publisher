<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\PageTree;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\Violation;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\FileUsage;
use Dwenzel\FortletPublisher\PageTree\PageTreeStatus;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Queue\EntryState;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use Dwenzel\FortletPublisher\Tests\Support\CountingDriverMiddleware;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Backend\Dto\Tree\Status\StatusInformation;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageTreeStatusTest extends FunctionalTestCase
{
    private const ADMIN = 1;
    private const EDITOR = 2;
    private const PUBLISHED_AT = 1797000000;

    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    protected array $configurationToUseInTestInstance = [
        'DB' => [
            'globalDriverMiddlewares' => [
                'fortlet-test/counting' => [
                    'target' => CountingDriverMiddleware::class,
                    'after' => ['typo3/core/custom-platform-driver-middleware', 'typo3/core/custom-pdo-driver-result-middleware'],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/be_users.csv');
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')
            ->update('pages', ['tstamp' => self::PUBLISHED_AT - 100], ['deleted' => 0]);
    }

    private function target(string $identifier): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('main')->get($identifier);
        self::assertNotNull($target);

        return $target;
    }

    private function published(int $uid, string $target, FileUsage $files = new FileUsage()): void
    {
        $this->get(PublicationRepository::class)->recordSuccess(
            new RecordReference('pages', $uid),
            $this->target($target),
            'id-' . $uid,
            PublicationKind::Page,
            'checksum',
            new \DateTimeImmutable('@' . self::PUBLISHED_AT),
            $files,
        );
    }

    private function file(int $uid, int $tstamp): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_file')->insert('sys_file', [
            'uid' => $uid,
            'storage' => 1,
            'identifier' => '/file-' . $uid . '.jpg',
            'name' => 'file-' . $uid . '.jpg',
            'tstamp' => $tstamp,
        ]);
    }

    /**
     * @param list<Violation> $violations
     */
    private function failed(int $uid, string $target, array $violations = []): void
    {
        $this->get(PublicationRepository::class)->recordFailure(
            new RecordReference('pages', $uid),
            $this->target($target),
            'id-' . $uid,
            PublicationKind::Page,
            Outcome::rejected(400, 'Invalid page', $violations),
            new \DateTimeImmutable('@' . (self::PUBLISHED_AT + 10)),
        );
    }

    private function waiting(int $uid, string $target, int $until): void
    {
        $this->get(PublicationRepository::class)->recordWait(
            new RecordReference('pages', $uid),
            $this->target($target),
            'id-' . $uid,
            PublicationKind::Page,
            new \DateTimeImmutable('@' . $until),
        );
    }

    private function edited(int $uid): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')
            ->update('pages', ['tstamp' => self::PUBLISHED_AT + 60], ['uid' => $uid]);
    }

    /**
     * @return array<int, list<StatusInformation>> status per page uid
     */
    private function statusFor(int $user, int ...$uids): array
    {
        $items = array_map(static fn(int $uid): array => ['identifier' => (string)$uid, '_page' => ['uid' => $uid]], $uids);
        $result = $this->get(PageTreeStatus::class)->addTo($items, $this->setUpBackendUser($user));
        $status = [];
        foreach ($result as $item) {
            self::assertIsArray($item);
            self::assertIsArray($item['_page']);
            $information = $item['statusInformation'] ?? [];
            self::assertIsArray($information);
            self::assertIsInt($item['_page']['uid']);
            $status[$item['_page']['uid']] = array_values(array_filter(
                $information,
                static fn(mixed $entry): bool => $entry instanceof StatusInformation,
            ));
        }

        return $status;
    }

    #[Test]
    public function publishedAndUnchanged(): void
    {
        $this->published(3, 'preview');

        $status = $this->statusFor(self::EDITOR, 3)[3];

        self::assertCount(1, $status);
        self::assertSame('Fortlet: Preview: published', $status[0]->label);
        self::assertSame(ContextualFeedbackSeverity::OK, $status[0]->severity);
        self::assertSame(PageTreeStatus::ICON, $status[0]->icon);
    }

    /**
     * @param array<string, int|string> $fields
     */
    private function contentElement(int $pid, int $tstamp, array $fields = []): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->insert('tt_content', ['pid' => $pid, 'CType' => 'text', 'tstamp' => $tstamp, ...$fields]);
    }

    #[Test]
    public function contentChangedAfterPublication(): void
    {
        $this->published(3, 'preview');
        $this->contentElement(3, self::PUBLISHED_AT - 50);
        self::assertSame('Fortlet: Preview: published', $this->statusFor(self::EDITOR, 3)[3][0]->label, 'older content');

        $this->contentElement(3, self::PUBLISHED_AT + 60);

        self::assertSame('Fortlet: Preview: edited since publication', $this->statusFor(self::EDITOR, 3)[3][0]->label);
    }

    #[Test]
    public function deletedContentCountsAsChange(): void
    {
        $this->published(3, 'preview');
        $this->contentElement(3, self::PUBLISHED_AT + 60, ['deleted' => 1, 'hidden' => 1]);

        self::assertSame('Fortlet: Preview: edited since publication', $this->statusFor(self::EDITOR, 3)[3][0]->label);
    }

    #[Test]
    public function changedTranslationsDoNotCount(): void
    {
        $this->published(3, 'preview');
        $this->contentElement(3, self::PUBLISHED_AT + 60, ['sys_language_uid' => 1]);
        $this->contentElement(2, self::PUBLISHED_AT + 60);

        self::assertSame('Fortlet: Preview: published', $this->statusFor(self::EDITOR, 3)[3][0]->label, 'translation and other page');
    }

    #[Test]
    public function editedAfterPublication(): void
    {
        $this->published(3, 'preview');
        $this->edited(3);

        $status = $this->statusFor(self::EDITOR, 3)[3][0];

        self::assertSame('Fortlet: Preview: edited since publication', $status->label);
        self::assertSame(ContextualFeedbackSeverity::WARNING, $status->severity);
    }

    #[Test]
    public function fileChangedAfterPublication(): void
    {
        $this->file(1, self::PUBLISHED_AT - 60);
        $this->file(2, self::PUBLISHED_AT + 60);
        $this->published(2, 'preview', new FileUsage([1]));
        $this->published(3, 'preview', new FileUsage([1, 2]));

        $status = $this->statusFor(self::EDITOR, 2, 3);

        self::assertSame('Fortlet: Preview: published', $status[2][0]->label);
        self::assertSame('Fortlet: Preview: edited since publication', $status[3][0]->label);
    }

    #[Test]
    public function theNumberOfQueriesDoesNotGrowWithThePages(): void
    {
        foreach ([2, 3, 6, 9, 10] as $uid) {
            $this->file($uid, self::PUBLISHED_AT - 60);
            $this->published($uid, 'preview', new FileUsage([$uid], [['tt_content', $uid, 'image']]));
        }
        $user = $this->setUpBackendUser(self::EDITOR);
        $status = $this->get(PageTreeStatus::class);
        $items = static fn(int ...$uids): array => array_map(static fn(int $uid): array => ['identifier' => (string)$uid, '_page' => ['uid' => $uid]], $uids);
        $status->addTo($items(2), $user);

        CountingDriverMiddleware::$statements = 0;
        $status->addTo($items(2), $user);
        $forOne = CountingDriverMiddleware::$statements;
        CountingDriverMiddleware::$statements = 0;
        $status->addTo($items(2, 3, 6, 9, 10), $user);
        $forFive = CountingDriverMiddleware::$statements;

        self::assertGreaterThan(0, $forOne);
        self::assertSame($forOne, $forFive);
    }

    #[Test]
    public function failureShowsTheFirstThreeViolations(): void
    {
        $this->failed(3, 'production', [
            new Violation('/parent', 'parent page is not stored'),
            new Violation('/data/title', 'is required'),
            new Violation('/data/date', 'is not a date'),
            new Violation('/data/teaser', 'is too long'),
            new Violation('/slots/main/0', 'unknown type'),
        ]);

        $status = $this->statusFor(self::ADMIN, 3)[3][0];

        self::assertSame(
            'Fortlet: Production: last attempt failed (rejected): Invalid page [/parent: parent page is not stored; /data/title: is required; /data/date: is not a date; and 2 more]',
            $status->label,
        );
    }

    #[Test]
    public function lastAttemptFailed(): void
    {
        $this->failed(3, 'production');

        $status = $this->statusFor(self::ADMIN, 3)[3][0];

        self::assertSame('Fortlet: Production: last attempt failed (rejected): Invalid page', $status->label);
        self::assertSame(ContextualFeedbackSeverity::ERROR, $status->severity);
    }

    #[Test]
    public function waitingPage(): void
    {
        $until = self::PUBLISHED_AT + 86400;
        $this->waiting(3, 'preview', $until);

        $status = $this->statusFor(self::EDITOR, 3)[3];

        self::assertCount(1, $status);
        self::assertSame(
            'Fortlet: Preview: not published, will be published on ' . BackendUtility::datetime($until),
            $status[0]->label,
        );
        self::assertSame(ContextualFeedbackSeverity::INFO, $status[0]->severity);
    }

    #[Test]
    public function neverPublishedPagesGetNoIndicator(): void
    {
        $this->published(3, 'preview');

        $status = $this->statusFor(self::EDITOR, 2, 3);

        self::assertSame([], $status[2]);
        self::assertCount(1, $status[3]);
    }

    #[Test]
    public function targetsTheEditorMayNotUseAreLeftOut(): void
    {
        $this->published(3, 'preview');
        $this->published(3, 'production');
        $this->published(2, 'production');

        $status = $this->statusFor(self::EDITOR, 2, 3);

        self::assertSame([], $status[2]);
        self::assertSame('Fortlet: Preview: published', $status[3][0]->label);
    }

    #[Test]
    public function mostImportantStateDecidesTheSeverity(): void
    {
        $this->published(3, 'preview');
        $this->published(3, 'production');
        $this->failed(3, 'production');

        $status = $this->statusFor(self::ADMIN, 3)[3][0];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $status->severity);
        self::assertSame('Fortlet: Preview: published; Production: last attempt failed (rejected): Invalid page', $status->label);
    }

    #[Test]
    public function existingStatusInformationIsKept(): void
    {
        $this->published(3, 'preview');
        $existing = new StatusInformation(label: 'Changed in workspace');
        $items = [['identifier' => '3', '_page' => ['uid' => 3], 'statusInformation' => [$existing]]];

        $result = $this->get(PageTreeStatus::class)->addTo($items, $this->setUpBackendUser(self::EDITOR));

        self::assertIsArray($result[0]);
        self::assertIsArray($result[0]['statusInformation']);
        self::assertCount(2, $result[0]['statusInformation']);
        self::assertSame($existing, $result[0]['statusInformation'][0]);
    }

    private function queued(int $uid, string $target, QueueAction $action): void
    {
        $this->get(QueueRepository::class)->enqueue(
            'main',
            $target,
            $uid,
            0,
            $action,
            self::ADMIN,
            [$uid => 0],
            new \DateTimeImmutable('@' . self::PUBLISHED_AT),
        );
    }

    #[Test]
    public function queuedPageWithoutRecord(): void
    {
        $this->queued(2, 'preview', QueueAction::Publish);

        $status = $this->statusFor(self::EDITOR, 2)[2];

        self::assertCount(1, $status);
        self::assertSame('Fortlet: Preview: queued for publication', $status[0]->label);
        self::assertSame(ContextualFeedbackSeverity::NOTICE, $status[0]->severity);
    }

    #[Test]
    public function queuedRemovalOfAPublishedPage(): void
    {
        $this->published(3, 'preview');
        $this->queued(3, 'preview', QueueAction::Remove);

        $status = $this->statusFor(self::EDITOR, 3)[3][0];

        self::assertSame('Fortlet: Preview: published, queued for removal', $status->label);
        self::assertSame(ContextualFeedbackSeverity::NOTICE, $status->severity);
    }

    #[Test]
    public function failureOutranksQueued(): void
    {
        $this->published(3, 'production');
        $this->failed(3, 'production');
        $this->queued(3, 'preview', QueueAction::Publish);

        $status = $this->statusFor(self::ADMIN, 3)[3][0];

        self::assertSame('Fortlet: Production: last attempt failed (rejected): Invalid page; Preview: queued for publication', $status->label);
        self::assertSame(ContextualFeedbackSeverity::ERROR, $status->severity);
    }

    #[Test]
    public function sentOrCancelledEntriesShowTheRecordAgain(): void
    {
        $this->published(3, 'preview');
        $this->queued(3, 'preview', QueueAction::Publish);
        $queue = $this->get(QueueRepository::class);
        foreach ($queue->queued('main', 'preview') as $entry) {
            $queue->mark([$entry->uid], EntryState::Sent, new \DateTimeImmutable('@' . self::PUBLISHED_AT));
        }

        self::assertSame('Fortlet: Preview: published', $this->statusFor(self::EDITOR, 3)[3][0]->label);
    }

    #[Test]
    public function queuedOnATargetTheEditorMayNotUseIsLeftOut(): void
    {
        $this->queued(2, 'production', QueueAction::Publish);

        self::assertSame([], $this->statusFor(self::EDITOR, 2)[2]);
    }
}
