<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Status;

use Dwenzel\FortletPublisher\Client\TargetClient;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\FileUsage;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Status\PageStateResolver;
use Dwenzel\FortletPublisher\Status\TargetState;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Pages count as edited when files or file reference fields their publication used change.
 */
final class FileChangesTest extends FunctionalTestCase
{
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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->publishedAt = time() - 3600;
        $GLOBALS['EXEC_TIME'] = time();
    }

    private function target(): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('images')->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    private function publish(?FileUsage $files = null): void
    {
        $document = $this->get(PageMapper::class)->map(280, $this->target());
        $this->get(PublicationRepository::class)->recordSuccess(
            $document->source,
            $this->target(),
            $document->fortletId,
            PublicationKind::Page,
            'sent',
            new \DateTimeImmutable('@' . $this->publishedAt),
            $files ?? $document->files,
        );
    }

    private function state(): TargetState
    {
        $states = $this->get(PageStateResolver::class)->forPages([280])[280] ?? [];
        self::assertCount(1, $states);

        return $states[0]->state;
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
     * @param array<string, mixed> $values
     */
    private function update(string $table, int $uid, array $values): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->update($table, $values, ['uid' => $uid]);
    }

    private function tstamp(string $table, int $uid): int
    {
        $value = $this->getConnectionPool()->getConnectionForTable($table)->select(['tstamp'], $table, ['uid' => $uid])->fetchOne();

        return is_numeric($value) ? (int)$value : 0;
    }

    #[Test]
    public function aPublishedPageWhoseFilesDidNotChangeIsPublished(): void
    {
        $this->publish();

        self::assertSame(TargetState::Published, $this->state());
    }

    #[Test]
    public function changingTheCropOfAnImageMarksThePage(): void
    {
        $this->publish();

        $this->dataHandler(['sys_file_reference' => [10 => ['crop' => '{"mobile":{"cropArea":{"x":0.5,"y":0,"width":0.5,"height":1},"selectedRatio":"NaN","focusArea":null}}']]]);

        self::assertSame(0, $this->tstamp('tt_content', 2806), 'the content element itself was not saved');
        self::assertSame(TargetState::Edited, $this->state());
    }

    #[Test]
    public function changingTheMetadataOfAFileMarksThePage(): void
    {
        $this->publish();

        $this->dataHandler(['sys_file_metadata' => [1 => ['alternative' => 'The whole team']]]);

        self::assertSame(TargetState::Edited, $this->state());
    }

    #[Test]
    public function changingATranslationOfTheMetadataDoesNotMarkThePage(): void
    {
        $this->publish();

        $this->getConnectionPool()->getConnectionForTable('sys_file_metadata')->insert('sys_file_metadata', [
            'file' => 1,
            'sys_language_uid' => 1,
            'l10n_parent' => 1,
            'alternative' => 'Unser Team',
            'tstamp' => time(),
        ]);

        self::assertSame(TargetState::Published, $this->state());
    }

    #[Test]
    public function replacingAFileMarksThePage(): void
    {
        $this->publish();
        $replacement = $this->instancePath . '/typo3temp/report-new.pdf';
        file_put_contents($replacement, "%PDF-1.4\n% a new version\n");

        $file = $this->get(ResourceFactory::class)->getFileObject(5);
        $file->getStorage()->replaceFile($file, $replacement);

        self::assertGreaterThan($this->publishedAt, $this->tstamp('sys_file', 5));
        self::assertSame(TargetState::Edited, $this->state());
    }

    #[Test]
    public function aRemovedFileMarksThePage(): void
    {
        $this->publish();

        $this->getConnectionPool()->getConnectionForTable('sys_file')->delete('sys_file', ['uid' => 3]);

        self::assertSame(TargetState::Edited, $this->state());
    }

    #[Test]
    public function aMissingFileMarksThePage(): void
    {
        $this->publish();

        $this->update('sys_file', 4, ['missing' => 1]);

        self::assertSame(TargetState::Edited, $this->state());
    }

    #[Test]
    public function addingAnImageToARelatedRecordMarksThePage(): void
    {
        $this->publish();

        $this->dataHandler(['sys_file_reference' => ['NEW1' => [
            'pid' => 280,
            'uid_local' => 4,
            'tablenames' => 'tx_fortlettest_contact',
            'uid_foreign' => 1,
            'fieldname' => 'photo',
        ]]]);

        self::assertSame(TargetState::Edited, $this->state());
    }

    #[Test]
    public function deletingAnImageOfARelatedRecordMarksThePage(): void
    {
        $this->publish();

        $this->dataHandler([], ['sys_file_reference' => [17 => ['delete' => 1]]]);

        self::assertSame(TargetState::Edited, $this->state());
    }

    #[Test]
    public function aFileThePageDoesNotUseDoesNotMarkIt(): void
    {
        $this->publish();

        $this->update('sys_file', 7, ['tstamp' => time()]);
        $this->getConnectionPool()->getConnectionForTable('sys_file_metadata')->insert('sys_file_metadata', ['file' => 7, 'title' => 'Film', 'tstamp' => time()]);

        self::assertSame(TargetState::Published, $this->state(), 'film.vimeo is left out by the file types of its field');
    }

    #[Test]
    public function aReferenceWithoutRecordDoesNotMarkThePage(): void
    {
        $this->publish();

        $this->getConnectionPool()->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
            'pid' => 280,
            'uid_local' => 1,
            'uid_foreign' => 0,
            'tablenames' => '',
            'fieldname' => '',
            'tstamp' => time(),
        ]);

        self::assertSame(TargetState::Published, $this->state());
    }

    #[Test]
    public function aPublicationWithoutRecordedFilesIsNotMarkedByThem(): void
    {
        $this->publish(new FileUsage());

        $this->dataHandler(['sys_file_metadata' => [1 => ['alternative' => 'The whole team']]]);

        self::assertSame(TargetState::Published, $this->state());
    }

    #[Test]
    public function aConfirmationAfterTheChangeEndsTheMark(): void
    {
        $this->publish();
        $this->dataHandler(['sys_file_metadata' => [1 => ['alternative' => 'The whole team']]]);
        self::assertSame(TargetState::Edited, $this->state());

        $this->get(PublicationRepository::class)->recordConfirmation(
            new RecordReference('pages', 280),
            $this->target(),
            $this->get(PageMapper::class)->map(280, $this->target())->files,
            new \DateTimeImmutable('@' . (time() + 1)),
        );

        self::assertSame(TargetState::Published, $this->state());
    }

    #[Test]
    public function changingFilesOnlyMarksThePages(): void
    {
        $client = new FakeTargetClient();
        $container = $this->getContainer();
        self::assertInstanceOf(Container::class, $container);
        $container->set(TargetClient::class, $client);
        $this->publish();
        $publication = $this->get(PublicationRepository::class)->find(new RecordReference('pages', 280), 'preview');
        $replacement = $this->instancePath . '/typo3temp/report-new.pdf';
        file_put_contents($replacement, "%PDF-1.4\n% a new version\n");

        $this->dataHandler([
            'sys_file_metadata' => [1 => ['alternative' => 'The whole team']],
            'sys_file_reference' => [17 => ['alternative' => 'Ada at work']],
        ]);
        $file = $this->get(ResourceFactory::class)->getFileObject(5);
        $file->getStorage()->replaceFile($file, $replacement);

        self::assertSame(TargetState::Edited, $this->state());
        self::assertSame([], $client->requests, 'nothing is sent');
        foreach (['tx_fortletpublisher_job', 'tx_fortletpublisher_job_entry'] as $table) {
            self::assertSame(0, $this->getConnectionPool()->getConnectionForTable($table)->count('uid', $table, []), $table . ' is empty');
        }
        self::assertEquals($publication, $this->get(PublicationRepository::class)->find(new RecordReference('pages', 280), 'preview'));
        self::assertSame(0, $this->tstamp('pages', 280));
        foreach ([2801, 2802, 2806, 2808, 2810, 2811] as $content) {
            self::assertSame(0, $this->tstamp('tt_content', $content), 'content element ' . $content);
        }
        self::assertSame(0, $this->tstamp('tx_fortlettest_contact', 1));
    }
}
