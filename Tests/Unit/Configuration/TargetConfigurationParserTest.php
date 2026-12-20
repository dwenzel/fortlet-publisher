<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Configuration;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetConfigurationError;
use Dwenzel\FortletPublisher\Configuration\TargetConfigurationParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TargetConfigurationParserTest extends UnitTestCase
{
    private const NAMESPACE = '3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10';
    private const SECRET = 'secret-key-0123456789';

    private TargetConfigurationParser $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new TargetConfigurationParser();
    }

    /**
     * @param list<mixed> $targets
     * @return array<string, mixed>
     */
    private static function configuration(array $targets, ?string $namespace = self::NAMESPACE): array
    {
        $configuration = ['rootPageId' => 1, 'fortletTargets' => $targets];
        if ($namespace !== null) {
            $configuration['fortletIdNamespace'] = $namespace;
        }

        return $configuration;
    }

    /**
     * @return array<string, string>
     */
    private static function entry(string $identifier, string $baseUrl = 'https://fortlet.example.org', string $apiKey = self::SECRET): array
    {
        return ['identifier' => $identifier, 'label' => ucfirst($identifier), 'baseUrl' => $baseUrl, 'apiKey' => $apiKey];
    }

    #[Test]
    public function siteWithTwoTargetsReportsBothInConfiguredOrder(): void
    {
        $result = $this->subject->parse('main', self::configuration([
            self::entry('preview', 'https://preview.example.org/'),
            self::entry('production', 'https://www.example.org'),
        ]));

        self::assertSame([], $result->errors);
        self::assertSame(['preview', 'production'], array_map(static fn(Target $t): string => $t->identifier, $result->targets));
        self::assertSame('Preview', $result->targets[0]->label);
        self::assertSame('https://preview.example.org', $result->targets[0]->baseUrl);
        self::assertSame(self::SECRET, $result->targets[0]->apiKey());
        self::assertSame('main', $result->targets[1]->siteIdentifier);
        self::assertSame(self::NAMESPACE, $result->idNamespace);
    }

    #[Test]
    public function siteWithoutTargetsReportsNoTargetsAndNoErrors(): void
    {
        $result = $this->subject->parse('main', ['rootPageId' => 1]);

        self::assertSame([], $result->targets);
        self::assertSame([], $result->errors);
    }

    #[Test]
    public function siteWithoutTargetsDoesNotNeedANamespace(): void
    {
        $result = $this->subject->parse('main', self::configuration([], null));

        self::assertSame([], $result->errors);
    }

    #[Test]
    public function fileBaseUrlIsReadWithoutTrailingSlash(): void
    {
        $entry = self::entry('preview') + ['fileBaseUrl' => 'https://cms.example.org/'];

        $result = $this->subject->parse('main', self::configuration([$entry, self::entry('production')]));

        self::assertSame([], $result->errors);
        self::assertSame('https://cms.example.org', $result->targets[0]->fileBaseUrl);
        self::assertNull($result->targets[1]->fileBaseUrl);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidFileBaseUrls(): array
    {
        return [
            'no scheme' => ['cms.example.org'],
            'relative' => ['/files'],
            'ftp' => ['ftp://cms.example.org'],
            'not a string' => [['https://cms.example.org']],
        ];
    }

    #[Test]
    #[DataProvider('invalidFileBaseUrls')]
    public function invalidFileBaseUrlMakesOnlyThatTargetUnusable(mixed $fileBaseUrl): void
    {
        $entry = self::entry('preview') + ['fileBaseUrl' => $fileBaseUrl];

        $result = $this->subject->parse('main', self::configuration([$entry, self::entry('production')]));

        self::assertSame(['production'], array_map(static fn(Target $t): string => $t->identifier, $result->targets));
        self::assertCount(1, $result->errors);
        self::assertSame('preview', $result->errors[0]->targetIdentifier);
        self::assertStringContainsString('base address for files', $result->errors[0]->message);
        if (is_string($fileBaseUrl)) {
            self::assertStringContainsString('"' . $fileBaseUrl . '"', $result->errors[0]->message);
        }
    }

    #[Test]
    public function missingLabelDefaultsToIdentifier(): void
    {
        $entry = self::entry('preview');
        unset($entry['label']);

        $result = $this->subject->parse('main', self::configuration([$entry]));

        self::assertSame('preview', $result->targets[0]->label);
    }

    #[Test]
    public function duplicateIdentifierMakesBothEntriesUnusable(): void
    {
        $result = $this->subject->parse('main', self::configuration([
            self::entry('preview'),
            self::entry('preview', 'https://other.example.org'),
            self::entry('production'),
        ]));

        self::assertSame(['production'], array_map(static fn(Target $t): string => $t->identifier, $result->targets));
        self::assertCount(1, $result->errors);
        self::assertSame('main', $result->errors[0]->siteIdentifier);
        self::assertSame('preview', $result->errors[0]->targetIdentifier);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidIdentifiers(): array
    {
        return [
            'uppercase' => ['Preview'],
            'colon' => ['pre:view'],
            'comma' => ['pre,view'],
            'pipe' => ['pre|view'],
            'space' => ['pre view'],
        ];
    }

    #[Test]
    #[DataProvider('invalidIdentifiers')]
    public function identifierWithForbiddenCharactersIsRejected(string $identifier): void
    {
        $result = $this->subject->parse('main', self::configuration([self::entry($identifier)]));

        self::assertSame([], $result->targets);
        self::assertSame($identifier, $result->errors[0]->targetIdentifier);
    }

    #[Test]
    public function entryWithoutIdentifierIsRejected(): void
    {
        $entry = self::entry('preview');
        unset($entry['identifier']);

        $result = $this->subject->parse('main', self::configuration([$entry]));

        self::assertSame([], $result->targets);
        self::assertStringContainsString('no identifier', $result->errors[0]->message);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidBaseUrls(): array
    {
        return [
            'relative' => ['/fortlet'],
            'no scheme' => ['fortlet.example.org'],
            'ftp' => ['ftp://fortlet.example.org'],
            'empty' => [''],
        ];
    }

    #[Test]
    #[DataProvider('invalidBaseUrls')]
    public function baseUrlMustBeAbsoluteHttpOrHttps(string $baseUrl): void
    {
        $result = $this->subject->parse('main', self::configuration([self::entry('preview', $baseUrl)]));

        self::assertSame([], $result->targets);
        self::assertStringContainsString('base URL', $result->errors[0]->message);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function emptyApiKeys(): array
    {
        return [
            'empty' => [''],
            'blank' => ['  '],
            'unresolved placeholder' => ['%env(FORTLET_PREVIEW_KEY)%'],
        ];
    }

    #[Test]
    #[DataProvider('emptyApiKeys')]
    public function emptyApiKeyMakesTargetUnusable(string $apiKey): void
    {
        $result = $this->subject->parse('main', self::configuration([self::entry('preview', apiKey: $apiKey)]));

        self::assertSame([], $result->targets);
        self::assertSame('preview', $result->errors[0]->targetIdentifier);
        self::assertStringContainsString('API key is empty', $result->errors[0]->message);
    }

    #[Test]
    public function missingNamespaceMakesAllTargetsUnusable(): void
    {
        $result = $this->subject->parse('main', self::configuration([self::entry('preview'), self::entry('production')], null));

        self::assertSame([], $result->targets);
        self::assertCount(1, $result->errors);
        self::assertNull($result->errors[0]->targetIdentifier);
        self::assertStringContainsString('fortletIdNamespace', $result->errors[0]->message);
        self::assertStringContainsString('missing', $result->errors[0]->message);
        self::assertStringContainsString('"main"', (string)$result->errors[0]);
    }

    #[Test]
    public function namespaceThatIsNoUuidMakesAllTargetsUnusable(): void
    {
        $result = $this->subject->parse('main', self::configuration([self::entry('preview')], 'preview'));

        self::assertSame([], $result->targets);
        self::assertStringContainsString('not a valid UUID', $result->errors[0]->message);
    }

    #[Test]
    public function namespaceIsNormalisedToLowercase(): void
    {
        $result = $this->subject->parse('main', self::configuration([self::entry('preview')], strtoupper(self::NAMESPACE)));

        self::assertSame(self::NAMESPACE, $result->idNamespace);
    }

    #[Test]
    public function targetsThatAreNotAListAreRejected(): void
    {
        $result = $this->subject->parse('main', ['fortletIdNamespace' => self::NAMESPACE, 'fortletTargets' => ['preview' => self::entry('preview')]]);

        self::assertSame([], $result->targets);
        self::assertStringContainsString('must be a list', $result->errors[0]->message);
    }

    #[Test]
    public function errorsNeverContainTheApiKey(): void
    {
        $result = $this->subject->parse('main', self::configuration([
            self::entry('preview', '/relative'),
            self::entry('Invalid'),
            self::entry('dup'),
            self::entry('dup'),
        ], 'nope'));

        self::assertNotSame([], $result->errors);
        foreach ($result->errors as $error) {
            self::assertInstanceOf(TargetConfigurationError::class, $error);
            self::assertStringNotContainsString(self::SECRET, (string)$error);
        }
    }

    #[Test]
    public function debugOutputOfTargetHidesTheApiKey(): void
    {
        $target = new Target('main', 'preview', 'Preview', 'https://preview.example.org', self::SECRET);

        self::assertStringNotContainsString(self::SECRET, print_r($target, true));
        self::assertStringNotContainsString(self::SECRET, var_export($target->__debugInfo(), true));
    }

    #[Test]
    public function targetBuildsUrlsBelowItsBaseUrl(): void
    {
        $target = new Target('main', 'preview', 'Preview', 'https://preview.example.org/fortlet', self::SECRET);

        self::assertSame('https://preview.example.org/fortlet/api/v1/backend/pages', $target->url('/api/v1/backend/pages'));
    }
}
