<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\DataMapper;
use Dwenzel\FortletPublisher\Tests\Unit\Mapping\BuiltInConverters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DatePatternTest extends TestCase
{
    private string $timezone;
    private mixed $tca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        $this->tca = $GLOBALS['TCA'] ?? null;
        $GLOBALS['TCA'] = RecordLanguageTest::tca();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
        $GLOBALS['TCA'] = $this->tca;
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $options
     */
    private static function convert(array $record, array $options): mixed
    {
        $data = (new DataMapper(BuiltInConverters::registry()))->map(
            'pages',
            $record,
            ['value' => new PropertyMapping('value', 'date', 'date', $options)],
            RecordLanguageTest::site(),
        );

        return $data['value'] ?? null;
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, ?string}>
     */
    public static function dates(): array
    {
        $german = ['date' => mktime(0, 0, 0, 10, 9, 2025), 'sys_language_uid' => 0];
        $friday = mktime(0, 0, 0, 10, 16, 2026);
        $time = ['date' => mktime(0, 0, 0, 3, 12, 2027), 'start_time' => 50400];
        $perLanguage = ['de' => "HH:mm 'Uhr'", '*' => 'HH:mm'];

        return [
            'short date in German' => [$german, ['pattern' => 'dd.MM.yy'], '09.10.25'],
            'long year' => [$german, ['pattern' => 'dd.MM.yyyy'], '09.10.2025'],
            'day and month alone' => [$german, ['pattern' => 'dd.'], '09.'],
            'native date field' => [['date' => '2025-10-09'], ['pattern' => 'dd.MM.yy'], '09.10.25'],
            'weekday in German' => [['date' => $friday, 'sys_language_uid' => 0], ['pattern' => 'EEEE'], 'Freitag'],
            'weekday in English' => [['date' => $friday, 'sys_language_uid' => 1], ['pattern' => 'EEEE'], 'Friday'],
            'weekday of all languages' => [['date' => $friday, 'sys_language_uid' => -1], ['pattern' => 'EEEE'], 'Freitag'],
            'time of day with literal text' => [$time, ['time' => 'start_time', 'pattern' => "HH:mm 'Uhr'"], '14:00 Uhr'],
            'time not set' => [['date' => $time['date'], 'start_time' => 0], ['time' => 'start_time', 'pattern' => 'HH:mm'], null],
            'fallback date' => [['date' => 0, 'start' => $german['date']], ['fallback' => 'start', 'pattern' => 'dd.MM.yy'], '09.10.25'],
            'no date' => [['date' => 0], ['pattern' => 'dd.MM.yy'], null],
            'pattern of the language' => [$time + ['sys_language_uid' => 0], ['time' => 'start_time', 'pattern' => $perLanguage], '14:00 Uhr'],
            'pattern for other languages' => [$time + ['sys_language_uid' => 1], ['time' => 'start_time', 'pattern' => $perLanguage], '14:00'],
            'language without a pattern' => [$time + ['sys_language_uid' => 1], ['time' => 'start_time', 'pattern' => ['de' => 'HH:mm']], null],
        ];
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $options
     */
    #[Test]
    #[DataProvider('dates')]
    public function datesAreFormattedByThePatternOfTheRecordsLanguage(array $record, array $options, ?string $expected): void
    {
        self::assertSame($expected, self::convert($record, $options));
    }

    #[Test]
    public function patternsOfOtherLanguagesUseTheirLocale(): void
    {
        $record = ['date' => mktime(0, 0, 0, 3, 12, 2027), 'start_time' => 50400, 'sys_language_uid' => 1];
        $options = ['time' => 'start_time', 'pattern' => ['de' => "HH:mm 'Uhr'", '*' => 'h:mm a']];
        // ICU versions differ in the space before AM/PM, so the expected text comes from ICU itself
        $expected = (new \IntlDateFormatter('en_US', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'Europe/Berlin', null, 'h:mm a'))
            ->format(new \DateTimeImmutable('2027-03-12 14:00', new \DateTimeZone('Europe/Berlin')));

        self::assertSame($expected, self::convert($record, $options));
        self::assertStringStartsWith('2:00', (string)$expected);
    }

    /**
     * @return array<string, array{array<string, mixed>, non-empty-string}>
     */
    public static function wrongOptions(): array
    {
        return [
            'pattern and format' => [['pattern' => 'dd.MM.yy', 'format' => 'date'], 'the options "pattern" and "format" exclude each other'],
            'empty pattern' => [['pattern' => ' '], 'the option "pattern" is a date pattern'],
            'empty map' => [['pattern' => []], 'the option "pattern" is a date pattern'],
            'list of patterns' => [['pattern' => ['dd.MM.yy']], 'the option "pattern" is a date pattern'],
            'pattern that is not text' => [['pattern' => ['de' => 5]], 'the option "pattern" is a date pattern'],
        ];
    }

    /**
     * @param array<string, mixed> $options
     * @param non-empty-string $problem
     */
    #[Test]
    #[DataProvider('wrongOptions')]
    public function wrongPatternsAreReported(array $options, string $problem): void
    {
        $problems = BuiltInConverters::registry()->get('date')
            ->validate(new PropertyMapping('value', 'date', 'date', $options), BuiltInConverters::registry());

        self::assertCount(1, $problems);
        self::assertStringStartsWith($problem, $problems[0]);
    }

    #[Test]
    public function patternsAreAccepted(): void
    {
        foreach (['dd.MM.yy', ['de' => "HH:mm 'Uhr'", '*' => 'h:mm a']] as $pattern) {
            $problems = BuiltInConverters::registry()->get('date')
                ->validate(new PropertyMapping('value', 'date', 'date', ['pattern' => $pattern, 'time' => 'start_time']), BuiltInConverters::registry());
            self::assertSame([], $problems);
        }
    }
}
