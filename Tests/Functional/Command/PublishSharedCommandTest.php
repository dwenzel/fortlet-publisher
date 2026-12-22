<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Command;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Command\PublishSharedCommand;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Mapping\FileDigests;
use Dwenzel\FortletPublisher\Mapping\FileUsageCollector;
use Dwenzel\FortletPublisher\Shared\SharedPublisher;
use Dwenzel\FortletPublisher\Shared\SharedSourceRegistry;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PublishSharedCommandTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'dwenzel/fortlet-publisher',
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Extensions/fortlet_test',
    ];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    private FakeTargetClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/shared.csv');
        $this->client = new FakeTargetClient();
    }

    /**
     * @param array<string, string> $arguments
     * @return array{int, string}
     */
    private function publishShared(array $arguments): array
    {
        $tester = new CommandTester(new PublishSharedCommand(
            $this->get(SiteFinder::class),
            $this->get(MappingRegistry::class),
            $this->get(TargetRegistry::class),
            new SharedPublisher($this->get(SharedSourceRegistry::class), $this->client, $this->get(FileUsageCollector::class), new FileUploader($this->client, $this->get(FileDigests::class))),
        ));
        $status = $tester->execute($arguments);

        return [$status, (string)preg_replace('/\s+/', ' ', $tester->getDisplay())];
    }

    #[Test]
    public function publishesToAllTargetsAndFailsWhenOneDocumentFails(): void
    {
        [$status, $display] = $this->publishShared(['site' => 'shared']);

        self::assertSame(Command::FAILURE, $status, 'the missing translation file fails');
        self::assertSame(['preview', 'preview', 'preview', 'live', 'live', 'live'], array_column($this->client->requests, 1));
        self::assertStringContainsString('Live lang (en-US) published', $display);
        self::assertStringContainsString('missing.xlf" was not found', $display);
        self::assertStringContainsString('4 of 10 shared document(s) could not be published', $display);
        self::assertStringContainsString('[WARNING] settings: The label "brand" is also the start of the label "brand.short"', $display);
    }

    #[Test]
    public function publishesASourceOfTheInstallationToAllTargets(): void
    {
        [$status, $display] = $this->publishShared(['site' => 'shared-footer']);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame(['footer@de-DE', 'footer@en-US', 'footer@de-DE', 'footer@en-US', 'footer@de-DE', 'footer@en-US'], array_column($this->client->requests, 2));
        self::assertSame(['preview', 'preview', 'live', 'live', 'uploads', 'uploads'], array_column($this->client->requests, 1));
        self::assertSame(['note' => 'shared-footer en'], $this->client->requests[1][3]);
        self::assertStringContainsString('6 shared document(s) published', $display);
    }

    #[Test]
    public function publishesToOneTarget(): void
    {
        $this->client->willAnswer(Outcome::success(200), Outcome::rejected(400, 'not declared'));

        [$status, $display] = $this->publishShared(['site' => 'shared', 'target' => 'live']);

        self::assertSame(Command::FAILURE, $status);
        self::assertSame(['live', 'live', 'live'], array_column($this->client->requests, 1));
        self::assertStringContainsString('lang (en-US) rejected: not declared', $display);
    }

    #[Test]
    public function siteWithoutSharedDocumentsSucceedsWithANote(): void
    {
        [$status, $display] = $this->publishShared(['site' => 'content']);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('has no shared documents', $display);
        self::assertSame([], $this->client->requests);
    }

    #[Test]
    public function unknownSiteAndTargetFail(): void
    {
        self::assertSame(Command::FAILURE, $this->publishShared(['site' => 'nowhere'])[0]);
        [$status, $display] = $this->publishShared(['site' => 'shared', 'target' => 'staging']);
        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('has no usable target "staging"', $display);
    }
}
