<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Shared;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\OutcomeKind;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Mapping\FileDigests;
use Dwenzel\FortletPublisher\Mapping\FileUsageCollector;
use Dwenzel\FortletPublisher\Shared\SharedPublisher;
use Dwenzel\FortletPublisher\Shared\SharedResult;
use Dwenzel\FortletPublisher\Shared\SharedSourceRegistry;
use Dwenzel\FortletPublisher\Tests\Functional\Fixtures\Extensions\fortlet_test\Classes\FooterSource;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SharedPublisherTest extends FunctionalTestCase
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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/shared.csv');
        $this->client = new FakeTargetClient();
    }

    private function site(): Site
    {
        return $this->get(SiteFinder::class)->getSiteByIdentifier('shared');
    }

    private function mapping(): MappingConfiguration
    {
        $mapping = $this->get(MappingRegistry::class)->forSite($this->site());
        self::assertNotNull($mapping);

        return $mapping;
    }

    /**
     * @return list<SharedResult>
     */
    private function publish(?Target $target = null): array
    {
        $target ??= $this->get(TargetRegistry::class)->forSite($this->site())->get('preview');
        self::assertNotNull($target);

        return (new SharedPublisher($this->get(SharedSourceRegistry::class), $this->client, $this->get(FileUsageCollector::class), new FileUploader($this->client, $this->get(FileDigests::class))))->publish($this->site(), $this->mapping(), $target);
    }

    /**
     * @return array<mixed>
     */
    private function sent(string $id): array
    {
        foreach ($this->client->requests as [$operation, , $requestId, $data]) {
            if ($operation === 'publishShared' && $requestId === $id && is_array($data)) {
                return $data;
            }
        }
        self::fail('No shared document ' . $id . ' was sent');
    }

    #[Test]
    public function sourcesComputeTheDocumentForTheTarget(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('shared-footer');
        $mapping = $this->get(MappingRegistry::class)->forSite($site);
        self::assertNotNull($mapping);
        $target = $this->get(TargetRegistry::class)->forSite($site)->get('live');
        self::assertNotNull($target);
        FooterSource::$lastTarget = null;

        (new SharedPublisher($this->get(SharedSourceRegistry::class), $this->client, $this->get(FileUsageCollector::class), new FileUploader($this->client, $this->get(FileDigests::class))))->publish($site, $mapping, $target);

        self::assertSame('live', FooterSource::$lastTarget);
    }

    #[Test]
    public function labelsArePublishedPerLanguageFromFilesInOrder(): void
    {
        $this->publish();

        self::assertSame(
            ['aria' => ['breadcrumb' => 'Brotkrumen'], 'label' => ['close' => 'Schließen', 'menu' => ['open' => 'Open menu'], 'search' => 'Seitensuche']],
            $this->sent('lang@de-DE'),
            'German, the site file overriding the components file, the source text where a translation is missing',
        );
        self::assertSame(
            ['aria' => ['breadcrumb' => 'Breadcrumb'], 'label' => ['close' => 'Close', 'menu' => ['open' => 'Open menu'], 'search' => 'Site search']],
            $this->sent('lang@en-US'),
        );
    }

    #[Test]
    public function documentsPerLanguageOnlyForTheLanguagesOfTheTarget(): void
    {
        $this->publish(new Target('shared', 'german', 'German', 'https://de.example.org', 'key-de'));

        $ids = array_column(array_filter($this->client->requests, static fn(array $request): bool => $request[0] === 'publishShared'), 2);
        self::assertContains('lang@de-DE', $ids);
        self::assertNotContains('lang@en-US', $ids, 'the target publishes the default language only');
    }

    #[Test]
    public function globalDocumentIsPublishedOnceWithoutLocale(): void
    {
        $this->publish();

        self::assertSame(['brand' => ['short' => 'Bsp.']], $this->sent('settings'), 'computed for the default language; "brand.short" wins as in TYPO3');
        $ids = array_column($this->client->requests, 2);
        self::assertSame(['lang@de-DE', 'lang@en-US', 'settings'], $ids);
    }

    #[Test]
    public function eachDocumentAndLocaleIsReported(): void
    {
        $this->client->willAnswer(Outcome::success(201), Outcome::rejected(400, 'The template set declares no shared data "lang"'));

        $results = array_map(static fn(SharedResult $result): array => [$result->label(), $result->outcome->kind], $this->publish());

        self::assertSame([
            ['lang (de-DE)', OutcomeKind::Success],
            ['lang (en-US)', OutcomeKind::Rejected],
            ['settings', OutcomeKind::Success],
            ['missing (de-DE)', OutcomeKind::Failed],
            ['missing (en-US)', OutcomeKind::Failed],
        ], $results);
    }

    #[Test]
    public function conflictingIdsAreAWarningOfTheResult(): void
    {
        $results = $this->publish();

        self::assertSame([[], [], ['The label "brand" is also the start of the label "brand.short", or the other way round; "brand.short" is used, as in TYPO3']], array_map(
            static fn(SharedResult $result): array => $result->warnings,
            array_slice($results, 0, 3),
        ));
        self::assertTrue($results[2]->outcome->isSuccess());
    }

    #[Test]
    public function aMissingFileIsNamedAndNothingIsSentForIt(): void
    {
        $results = $this->publish();
        $last = array_pop($results);
        self::assertNotNull($last);

        self::assertStringContainsString('missing.xlf" was not found', $last->outcome->message);
        self::assertNotContains('missing@de-DE', array_column($this->client->requests, 2));
    }

    #[Test]
    public function filesOfSharedDocumentsAreUploadedBeforeTheDocument(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/images.csv');
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('shared-footer');
        $mapping = $this->get(MappingRegistry::class)->forSite($site);
        self::assertNotNull($mapping);
        $target = $this->get(TargetRegistry::class)->forSite($site)->get('uploads');
        self::assertNotNull($target);
        $digest = hash_file('sha256', $this->instancePath . '/fileadmin/images/logo.svg');
        FooterSource::$logo = '1:/images/logo.svg';
        $this->client->uploadAnswers[(string)$digest] = Outcome::failed(415, 'Type not allowed');

        try {
            $results = (new SharedPublisher($this->get(SharedSourceRegistry::class), $this->client, $this->get(FileUsageCollector::class), new FileUploader($this->client, $this->get(FileDigests::class))))->publish($site, $mapping, $target);
        } finally {
            FooterSource::$logo = null;
        }

        self::assertSame([$digest], array_values(array_unique(array_map(static fn(array $upload): string => $upload[1], $this->client->uploads))));
        $footer = array_values(array_filter($results, static fn(SharedResult $result): bool => $result->name === 'footer'));
        self::assertNotSame([], $footer);
        foreach ($footer as $result) {
            self::assertFalse($result->outcome->isSuccess());
            self::assertStringContainsString('logo.svg', $result->outcome->message);
        }
        self::assertSame([], array_filter($this->client->requests, static fn(array $request): bool => str_starts_with($request[2], 'footer')), 'the footer is not sent');
    }
}
