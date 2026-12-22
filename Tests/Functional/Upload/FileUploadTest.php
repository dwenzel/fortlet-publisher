<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Upload;

use Dwenzel\FortletPublisher\Client\BatchEntry;
use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\OutcomeKind;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\FileDigests;
use Dwenzel\FortletPublisher\Mapping\PageDocument;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\SourcedEntry;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileUploadTest extends FunctionalTestCase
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

    private FakeTargetClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/images.csv');
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/_processed_', true);
        $this->client = new FakeTargetClient();
    }

    private function publisher(): Publisher
    {
        return new Publisher(
            $this->client,
            $this->get(PublicationRepository::class),
            new CanonicalJson(),
            $this->get(Context::class),
            new FileUploader($this->client, $this->get(FileDigests::class)),
        );
    }

    private function target(string $identifier): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('images')->get($identifier);
        self::assertNotNull($target);

        return $target;
    }

    private function page(int $uid, Target $target): PageDocument
    {
        return $this->get(PageMapper::class)->map($uid, $target);
    }

    /**
     * @return list<string> the operations sent, without uploads
     */
    private function operations(): array
    {
        return array_map(static fn(array $request): string => $request[0], $this->client->requests);
    }

    private function digest(string $path): string
    {
        return (string)hash_file('sha256', $this->instancePath . '/' . $path);
    }

    #[Test]
    public function filesTheTargetLacksAreUploadedBeforeThePage(): void
    {
        $target = $this->target('uploads');
        $page = $this->page(280, $target);
        $logo = $this->digest('fileadmin/images/logo.svg');
        $this->client->heldFiles = [$logo];

        $outcome = $this->publisher()->publishPage($target, $page->source, $page->fortletId, $page->document, $page->files);

        self::assertTrue($outcome->isSuccess());
        self::assertSame(['publishPage'], $this->operations());
        self::assertCount(1, $this->client->missingRequests);
        self::assertEqualsCanonicalizing(array_keys($page->files->uploads), $this->client->missingRequests[0]);
        $uploaded = array_map(static fn(array $upload): string => $upload[1], $this->client->uploads);
        self::assertNotContains($logo, $uploaded, 'a file the target holds is not uploaded again');
        self::assertEqualsCanonicalizing(array_values(array_diff(array_keys($page->files->uploads), [$logo])), $uploaded);
        foreach ($this->client->uploads as [, $digest, $mediaType, $content]) {
            self::assertSame($digest, hash('sha256', $content), 'the content sent has the digest it is named by');
            self::assertSame($page->files->uploads[$digest]->mediaType, $mediaType);
        }
    }

    #[Test]
    public function nothingIsUploadedWhenTheTargetHoldsEveryFile(): void
    {
        $target = $this->target('uploads');
        $page = $this->page(280, $target);
        $this->client->heldFiles = array_keys($page->files->uploads);

        $this->publisher()->publishPage($target, $page->source, $page->fortletId, $page->document, $page->files);

        self::assertSame([], $this->client->uploads);
        self::assertSame(['publishPage'], $this->operations());
    }

    #[Test]
    public function pageIsNotSentWhenAFileIsRefused(): void
    {
        $target = $this->target('uploads');
        $page = $this->page(280, $target);
        $report = $this->digest('fileadmin/images/report.pdf');
        $this->client->uploadAnswers[$report] = Outcome::failed(413, 'File too large');

        $outcome = $this->publisher()->publishPage($target, $page->source, $page->fortletId, $page->document, $page->files);

        self::assertSame(OutcomeKind::Failed, $outcome->kind);
        self::assertStringContainsString('report.pdf (' . substr($report, 0, 12) . '): refused by the target as too large', $outcome->message);
        self::assertSame([], $this->operations(), 'the page is not sent');
        $publication = $this->get(PublicationRepository::class)->find($page->source, 'uploads');
        self::assertNotNull($publication);
        self::assertTrue($publication->hasFailure());
        self::assertStringContainsString('report.pdf', $publication->failureMessage);
    }

    #[Test]
    public function unreadableFileStopsThePage(): void
    {
        $target = $this->target('uploads');
        $page = $this->page(280, $target);
        $path = $this->instancePath . '/fileadmin/images/report.pdf';
        rename($path, $path . '.away');
        try {
            $outcome = $this->publisher()->publishPage($target, $page->source, $page->fortletId, $page->document, $page->files);
        } finally {
            rename($path . '.away', $path);
        }

        self::assertSame(OutcomeKind::Failed, $outcome->kind);
        self::assertStringContainsString('report.pdf', $outcome->message);
        self::assertStringContainsString('could not be read', $outcome->message);
        self::assertSame([], $this->operations());
    }

    #[Test]
    public function failedQuestionForMissingFilesStopsThePage(): void
    {
        $target = $this->target('uploads');
        $page = $this->page(280, $target);
        $this->client->missingAnswer = Outcome::failed(null, 'Target could not be reached');

        $outcome = $this->publisher()->publishPage($target, $page->source, $page->fortletId, $page->document, $page->files);

        self::assertSame(OutcomeKind::Failed, $outcome->kind);
        self::assertStringContainsString('could not be asked for its files', $outcome->message);
        self::assertSame([], $this->operations());
    }

    #[Test]
    public function batchUploadsSharedFilesOnceAndSendsTheEntriesWhoseFilesAreThere(): void
    {
        $target = $this->target('uploads');
        $page = $this->page(280, $target);
        $child = $this->page(281, $target);
        $report = $this->digest('fileadmin/images/report.pdf');
        $this->client->uploadAnswers[$report] = Outcome::failed(415, 'Type not allowed');
        $entries = [
            new SourcedEntry($child->source, BatchEntry::publishPage($child->fortletId, $child->document), $child->files),
            new SourcedEntry($page->source, BatchEntry::publishPage($page->fortletId, $page->document), $page->files),
            new SourcedEntry($child->source, BatchEntry::publishPage($child->fortletId, $child->document), $child->files),
        ];

        $result = $this->publisher()->batch($target, $entries);

        self::assertCount(1, $this->client->missingRequests, 'the files of all entries are asked for once');
        $uploaded = array_map(static fn(array $upload): string => $upload[1], $this->client->uploads);
        self::assertSame(array_values(array_unique($uploaded)), $uploaded, 'each file is uploaded once');
        self::assertCount(3, $result->outcomes);
        self::assertTrue($result->outcomes[0]->isSuccess());
        self::assertSame(OutcomeKind::Failed, $result->outcomes[1]->kind);
        self::assertStringContainsString('report.pdf', $result->outcomes[1]->message);
        self::assertStringContainsString('type it does not allow (application/pdf)', $result->outcomes[1]->message);
        self::assertTrue($result->outcomes[2]->isSuccess());
        self::assertSame(['batch:publishPage', 'batch:publishPage'], $this->operations(), 'the entry with the refused file is not sent');
    }

    #[Test]
    public function targetWithExternalFilesUploadsNothing(): void
    {
        $target = $this->target('preview');
        $page = $this->page(280, $target);

        $this->publisher()->publishPage($target, $page->source, $page->fortletId, $page->document, $page->files);

        self::assertSame([], $this->client->missingRequests);
        self::assertSame(['publishPage'], $this->operations());
    }
}
