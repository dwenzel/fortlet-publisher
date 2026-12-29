<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Configuration;

use Dwenzel\FortletPublisher\Configuration\FileDelivery;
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
        $configuration = ['rootPageId' => 1, 'base' => 'https://www.example.org/', 'fortletTargets' => $targets];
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

    /**
     * @param list<mixed> $targets
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function multilingual(array $targets, array $extra = []): array
    {
        return [
            ...self::configuration($targets),
            'languages' => [
                ['languageId' => 0, 'locale' => 'de_DE.UTF-8'],
                ['languageId' => 1, 'locale' => 'en_US.UTF-8'],
                ['languageId' => 2, 'locale' => 'fr_FR.UTF-8'],
                ['languageId' => 3, 'locale' => 'it_IT.UTF-8', 'enabled' => false],
            ],
            ...$extra,
        ];
    }

    #[Test]
    public function targetsPublishTheDefaultLanguageAndTheLanguagesTheyList(): void
    {
        $result = $this->subject->parse('main', self::multilingual([
            [...self::entry('preview'), 'languages' => [2, 1]],
            self::entry('production'),
        ]));

        self::assertSame([], $result->errors);
        self::assertSame([0, 1, 2], $result->get('preview')?->languages, 'in the order of the site');
        self::assertSame([0], $result->get('production')?->languages);
        self::assertTrue($result->get('preview')->publishesLanguage(1));
        self::assertFalse($result->get('production')->publishesLanguage(1));
    }

    #[Test]
    public function siteMayPublishAllItsEnabledLanguagesToEveryTarget(): void
    {
        $result = $this->subject->parse('main', self::multilingual([self::entry('preview')], ['fortletLanguages' => 'all']));

        self::assertSame([0, 1, 2], $result->get('preview')?->languages);
    }

    /**
     * @return array<string, array{array<string, mixed>, mixed, string}>
     */
    public static function invalidLanguages(): array
    {
        return [
            'unknown language' => [[], [7], 'the site has no language 7'],
            'disabled language' => [[], [3], 'the site has no language 3'],
            'not a list' => [[], '1', '"languages" lists ids of site languages'],
            'listed with all' => [['fortletLanguages' => 'all'], [1], '"languages" is not used with "fortletLanguages: all"'],
        ];
    }

    /**
     * @param array<string, mixed> $extra
     */
    #[Test]
    #[DataProvider('invalidLanguages')]
    public function invalidLanguagesMakeTheTargetUnusable(array $extra, mixed $languages, string $message): void
    {
        $result = $this->subject->parse('main', self::multilingual([[...self::entry('preview'), 'languages' => $languages]], $extra));

        self::assertSame([], $result->targets);
        self::assertSame([$message], array_map(static fn($error): string => $error->message, $result->errors));
    }

    #[Test]
    public function unknownLanguageModeIsReportedAndPublishesTheDefaultLanguage(): void
    {
        $result = $this->subject->parse('main', self::multilingual([[...self::entry('preview'), 'languages' => [1]]], ['fortletLanguages' => 'some']));

        self::assertSame([0], $result->get('preview')?->languages);
        self::assertSame(['"fortletLanguages" is "perTarget" or "all"; only the default language is published'], array_map(static fn($error): string => $error->message, $result->errors));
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

    #[Test]
    public function targetsReceiveExternalFilesByDefault(): void
    {
        $result = $this->subject->parse('main', self::configuration([self::entry('preview'), self::entry('upload') + ['files' => 'upload']]));

        self::assertSame([], $result->errors);
        self::assertSame(FileDelivery::External, $result->targets[0]->files);
        self::assertFalse($result->targets[0]->uploadsFiles());
        self::assertSame(FileDelivery::Upload, $result->targets[1]->files);
        self::assertTrue($result->targets[1]->uploadsFiles());
    }

    #[Test]
    public function unknownWayOfReceivingFilesMakesTheTargetUnusable(): void
    {
        $result = $this->subject->parse('main', self::configuration([self::entry('preview') + ['files' => 'copy']]));

        self::assertSame([], $result->targets);
        self::assertCount(1, $result->errors);
        self::assertStringContainsString('"files"', $result->errors[0]->message);
        self::assertStringContainsString('upload', $result->errors[0]->message);
    }

    #[Test]
    public function externalFilesNeedAnAbsoluteAddress(): void
    {
        $configuration = self::configuration([
            self::entry('preview'),
            self::entry('hosted') + ['fileBaseUrl' => 'https://cms.example.org'],
            self::entry('upload') + ['files' => 'upload'],
        ]);
        $configuration['base'] = '/';

        $result = $this->subject->parse('main', $configuration);

        self::assertSame(['hosted', 'upload'], array_map(static fn(Target $target): string => $target->identifier, $result->targets));
        self::assertCount(1, $result->errors);
        self::assertSame('preview', $result->errors[0]->targetIdentifier);
        self::assertStringContainsString('cannot be absolute', $result->errors[0]->message);
    }

    #[Test]
    public function pageLifetimesAreSentUnlessATargetTurnsThemOff(): void
    {
        $entry = self::entry('preview') + ['pageLifetimes' => false];

        $result = $this->subject->parse('main', self::configuration([$entry, self::entry('production')]));

        self::assertSame([], $result->errors);
        self::assertFalse($result->targets[0]->pageLifetimes);
        self::assertTrue($result->targets[1]->pageLifetimes);
    }

    #[Test]
    public function pageLifetimesOtherThanTrueOrFalseMakeTheTargetUnusable(): void
    {
        $entry = self::entry('preview') + ['pageLifetimes' => 'sometimes'];

        $result = $this->subject->parse('main', self::configuration([$entry, self::entry('production')]));

        self::assertSame(['production'], array_map(static fn(Target $t): string => $t->identifier, $result->targets));
        self::assertSame('preview', $result->errors[0]->targetIdentifier);
        self::assertStringContainsString('"pageLifetimes"', $result->errors[0]->message);
    }
}
