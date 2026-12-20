<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Configuration;

use Dwenzel\FortletPublisher\Configuration\SiteTargets;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TargetRegistryTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/sites' => 'typo3conf/sites',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        putenv('FORTLET_PREVIEW_KEY=preview-secret');
        putenv('FORTLET_PRODUCTION_KEY=production-secret');
        putenv('FORTLET_ENV_KEY_TEST');
    }

    protected function tearDown(): void
    {
        putenv('FORTLET_PREVIEW_KEY');
        putenv('FORTLET_PRODUCTION_KEY');
        putenv('FORTLET_ENV_KEY_TEST');
        parent::tearDown();
    }

    /**
     * Sites read without caches, so that environment variables set in a test apply.
     */
    private function targetsOf(string $siteIdentifier): SiteTargets
    {
        $registry = $this->get(TargetRegistry::class);
        foreach ($this->get(SiteFinder::class)->getAllSites(false) as $site) {
            if ($site->getIdentifier() === $siteIdentifier) {
                return $registry->forSite($site);
            }
        }
        self::fail('Site ' . $siteIdentifier . ' not found');
    }

    /**
     * @return list<string>
     */
    private static function identifiers(SiteTargets $siteTargets): array
    {
        return array_map(static fn(Target $target): string => $target->identifier, $siteTargets->targets);
    }

    #[Test]
    public function siteWithTwoTargetsProvidesBothWithKeysFromTheEnvironment(): void
    {
        $result = $this->targetsOf('two-targets');

        self::assertSame([], $result->errors);
        self::assertSame(['preview', 'production'], self::identifiers($result));
        self::assertSame('Preview', $result->targets[0]->label);
        self::assertSame('https://preview.example.org', $result->targets[0]->baseUrl);
        self::assertSame('preview-secret', $result->targets[0]->apiKey());
        self::assertSame('production-secret', $result->targets[1]->apiKey());
        self::assertSame('https://cms.example.org', $result->targets[0]->fileBaseUrl);
        self::assertNull($result->targets[1]->fileBaseUrl);
        self::assertSame('3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10', $result->idNamespace);
    }

    #[Test]
    public function siteWithoutTargetsProvidesNone(): void
    {
        $result = $this->targetsOf('no-targets');

        self::assertSame([], $result->targets);
        self::assertSame([], $result->errors);
    }

    #[Test]
    public function targetsOfOneSiteAreNotAvailableToAnother(): void
    {
        self::assertNull($this->targetsOf('no-targets')->get('preview'));
        self::assertNotNull($this->targetsOf('two-targets')->get('preview'));
    }

    #[Test]
    public function duplicateIdentifierIsReportedWithSiteAndIdentifier(): void
    {
        $result = $this->targetsOf('duplicate');

        self::assertSame([], $result->targets);
        self::assertSame('duplicate', $result->errors[0]->siteIdentifier);
        self::assertSame('preview', $result->errors[0]->targetIdentifier);
    }

    #[Test]
    public function missingNamespaceMakesTheSiteTargetsUnusable(): void
    {
        $result = $this->targetsOf('missing-namespace');

        self::assertSame([], $result->targets);
        self::assertStringContainsString('missing', $result->errors[0]->message);
    }

    #[Test]
    public function invalidNamespaceMakesTheSiteTargetsUnusable(): void
    {
        $result = $this->targetsOf('invalid-namespace');

        self::assertSame([], $result->targets);
        self::assertStringContainsString('not a valid UUID', $result->errors[0]->message);
    }

    #[Test]
    public function apiKeyFromASetEnvironmentVariableIsUsed(): void
    {
        putenv('FORTLET_ENV_KEY_TEST=from-environment');

        $result = $this->targetsOf('env-key');

        self::assertSame(['preview'], self::identifiers($result));
        self::assertSame('from-environment', $result->targets[0]->apiKey());
    }

    #[Test]
    public function apiKeyFromAMissingEnvironmentVariableMakesTheTargetUnusable(): void
    {
        $result = $this->targetsOf('env-key');

        self::assertSame([], $result->targets);
        self::assertSame('preview', $result->errors[0]->targetIdentifier);
        self::assertStringContainsString('API key is empty', $result->errors[0]->message);
    }

    #[Test]
    public function allListsTheTargetsOfEverySite(): void
    {
        $sites = array_map(
            static fn(SiteTargets $siteTargets): string => $siteTargets->siteIdentifier,
            $this->get(TargetRegistry::class)->all(),
        );
        sort($sites);

        self::assertSame(['duplicate', 'env-key', 'invalid-namespace', 'missing-namespace', 'no-targets', 'two-targets'], $sites);
    }
}
