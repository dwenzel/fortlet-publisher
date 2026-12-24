<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\DataMapper;
use Dwenzel\FortletPublisher\Tests\Unit\Mapping\BuiltInConverters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FileSizeConverterTest extends TestCase
{
    private mixed $tca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tca = $GLOBALS['TCA'] ?? null;
        $GLOBALS['TCA'] = RecordLanguageTest::tca();
    }

    protected function tearDown(): void
    {
        $GLOBALS['TCA'] = $this->tca;
        parent::tearDown();
    }

    /**
     * @param array<string, PropertyMapping> $properties
     * @return array<string, mixed>
     */
    private static function map(mixed $size, int $language, array $properties): array
    {
        return (new DataMapper(BuiltInConverters::registry()))->map(
            'sys_file_reference',
            ['size' => $size, 'sys_language_uid' => $language],
            $properties,
            RecordLanguageTest::site(),
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function convert(mixed $size, int $language, array $options = []): mixed
    {
        return self::map($size, $language, ['size' => new PropertyMapping('size', 'size', 'fileSize', $options)])['size'] ?? null;
    }

    /**
     * @return array<string, array{mixed, int, ?string, 3?: array<string, mixed>}>
     */
    public static function sizes(): array
    {
        return [
            'kilobytes in German' => [526797, 0, '514,45 KB'],
            'kilobytes in English' => [526797, 1, '514.45 KB'],
            'size as text' => ['526797', 1, '514.45 KB'],
            'small file' => [800, 1, '800 B'],
            'empty file' => [0, 1, '0 B'],
            'one kilobyte' => [1024, 1, '1.00 KB'],
            'megabytes with thousands' => [1073741823, 1, '1,024.00 MB'],
            'megabytes in German' => [1073741823, 0, '1.024,00 MB'],
            'gigabytes' => [5 * 1024 ** 3, 1, '5.00 GB'],
            'rounded half up' => [1152, 1, '1.13 KB'],
            'negative' => [-1, 1, null],
            'not a number' => ['large', 1, null],
            'fraction' => [1.5, 1, null],
            'no value' => [null, 1, null],
            'separator fixed by the mapping' => [526797, 0, '514.45 KB', ['decimalSeparator' => '.']],
            'thousands separator fixed' => [1073741823, 1, '1 024.00 MB', ['thousandsSeparator' => ' ']],
            'no decimals and own units' => [2831155, 1, '3 MiB', ['decimals' => 0, 'units' => ['Byte', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB']]],
            'own units for bytes' => [800, 1, '800 Byte', ['units' => ['Byte', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB']]],
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Test]
    #[DataProvider('sizes')]
    public function bytesAreFormattedInTheRecordsLanguage(mixed $size, int $language, ?string $expected, array $options = []): void
    {
        self::assertSame($expected, self::convert($size, $language, $options));
    }

    #[Test]
    public function rawAndFormattedSizeSideBySide(): void
    {
        $data = self::map(526797, 1, [
            'bytes' => new PropertyMapping('bytes', 'size', 'integer'),
            'size' => new PropertyMapping('size', 'size', 'fileSize'),
        ]);

        self::assertSame(['bytes' => 526797, 'size' => '514.45 KB'], $data);
    }

    /**
     * @return array<string, array{array<string, mixed>, non-empty-string}>
     */
    public static function wrongOptions(): array
    {
        return [
            'too few units' => [['units' => ['B', 'KB']], 'the option "units" is a list of 6 texts'],
            'units as text' => [['units' => 'B'], 'the option "units" is a list of 6 texts'],
            'negative decimals' => [['decimals' => -1], 'the option "decimals" is a whole number of zero or more'],
            'decimals as text' => [['decimals' => '2'], 'the option "decimals" is a whole number of zero or more'],
            'separator that is not text' => [['decimalSeparator' => 1], 'the option "decimalSeparator" is a text'],
            'unknown option' => [['precision' => 2], 'the converter "fileSize" has no option "precision"'],
        ];
    }

    /**
     * @param array<string, mixed> $options
     * @param non-empty-string $problem
     */
    #[Test]
    #[DataProvider('wrongOptions')]
    public function wrongOptionsAreReported(array $options, string $problem): void
    {
        $problems = BuiltInConverters::registry()->get('fileSize')
            ->validate(new PropertyMapping('size', 'size', 'fileSize', $options), BuiltInConverters::registry());

        self::assertCount(1, $problems);
        self::assertStringStartsWith($problem, $problems[0]);
    }
}
