<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Converter\ConversionContext;
use Dwenzel\FortletPublisher\Mapping\Converter\RecordLanguage;
use Dwenzel\FortletPublisher\Mapping\DataMapper;
use Dwenzel\FortletPublisher\Tests\Unit\Mapping\BuiltInConverters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Site\Entity\Site;

final class RecordLanguageTest extends TestCase
{
    private mixed $tca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tca = $GLOBALS['TCA'] ?? null;
        $GLOBALS['TCA'] = self::tca();
    }

    protected function tearDown(): void
    {
        $GLOBALS['TCA'] = $this->tca;
        parent::tearDown();
    }

    /**
     * Tables with a language field, and one without, as in TYPO3.
     *
     * @return array<string, mixed>
     */
    public static function tca(): array
    {
        $language = ['ctrl' => ['languageField' => 'sys_language_uid']];

        return ['tt_content' => $language, 'pages' => $language, 'sys_file_reference' => $language, 'tx_plain' => ['ctrl' => []]];
    }

    /**
     * A site with German as default language and English.
     */
    public static function site(): Site
    {
        return new Site('main', 1, [
            'base' => 'https://example.org/',
            'languages' => [
                ['languageId' => 0, 'locale' => 'de_DE.UTF-8', 'base' => '/', 'title' => 'Deutsch'],
                ['languageId' => 1, 'locale' => 'en_US.UTF-8', 'base' => '/en/', 'title' => 'English'],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $record
     */
    private static function context(string $table, array $record): ConversionContext
    {
        return new ConversionContext($table, $record, self::site(), new DataMapper(BuiltInConverters::registry()));
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string, string}>
     */
    public static function records(): array
    {
        return [
            'default language' => ['tt_content', ['sys_language_uid' => 0], 'de_DE', 'de'],
            'translation' => ['tt_content', ['sys_language_uid' => 1], 'en_US', 'en'],
            'language as text' => ['pages', ['sys_language_uid' => '1'], 'en_US', 'en'],
            'all languages' => ['tt_content', ['sys_language_uid' => -1], 'de_DE', 'de'],
            'language the site does not have' => ['tt_content', ['sys_language_uid' => 7], 'de_DE', 'de'],
            'no language in the record' => ['tt_content', [], 'de_DE', 'de'],
            'table without language field' => ['tx_plain', ['sys_language_uid' => 1], 'de_DE', 'de'],
            'file reference' => ['sys_file_reference', ['sys_language_uid' => 1], 'en_US', 'en'],
        ];
    }

    /**
     * @param array<string, mixed> $record
     */
    #[Test]
    #[DataProvider('records')]
    public function languageOfTheRecord(string $table, array $record, string $locale, string $code): void
    {
        $context = self::context($table, $record);

        self::assertSame($locale, RecordLanguage::locale($context));
        self::assertSame($code, RecordLanguage::code($context));
    }
}
