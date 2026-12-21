<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\DataMapper;
use Dwenzel\FortletPublisher\Tests\Unit\Mapping\BuiltInConverters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Site\Entity\Site;

final class ConvertersTest extends TestCase
{
    private string $timezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, PropertyMapping> $properties
     * @return array<string, mixed>
     */
    private static function map(array $record, array $properties): array
    {
        return (new DataMapper(BuiltInConverters::registry()))
            ->map('tt_content', $record, $properties, new Site('main', 1, []));
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function convert(string $converter, mixed $value, array $options = []): mixed
    {
        return self::map(['field' => $value], ['value' => new PropertyMapping('value', 'field', $converter, $options)])['value'] ?? null;
    }

    /**
     * @return array<string, array{string, mixed, mixed, 3?: array<string, mixed>}>
     */
    public static function conversions(): array
    {
        $flexForm = '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data>'
            . '<sheet index="sDEF"><language index="lDEF"><field index="settings.title"><value index="vDEF">News</value></field></language></sheet>'
            . '<sheet index="extra"><language index="lDEF"><field index="settings.limit"><value index="vDEF">5</value></field></language></sheet>'
            . '</data></T3FlexForms>';

        return [
            'text' => ['text', 'Hello', 'Hello'],
            'text from number' => ['text', 42, '42'],
            'empty text is left out' => ['text', '', null],
            'integer' => ['integer', '12', 12],
            'integer zero is a value' => ['integer', '0', 0],
            'not an integer' => ['integer', 'twelve', null],
            'number' => ['number', '2.5', 2.5],
            'boolean set' => ['boolean', 1, true],
            'boolean unset' => ['boolean', '0', false],
            'date and time from timestamp' => ['date', 1803889800, '2027-03-01T09:30:00+01:00'],
            'date from timestamp' => ['date', 1803889800, '2027-03-01', ['format' => 'date']],
            'date from native field' => ['date', '2027-03-01 09:30:00', '2027-03-01T09:30:00+01:00'],
            'empty timestamp' => ['date', 0, null],
            'empty native date' => ['date', '0000-00-00 00:00:00', null],
            'lines' => ['lines', "Berlin\r\n  Hamburg \n\nMunich", ['Berlin', 'Hamburg', 'Munich']],
            'no lines' => ['lines', "\n \n", null],
            'flexform value' => ['flexform', $flexForm, 'News', ['path' => 'settings.title']],
            'flexform value converted, from another sheet' => ['flexform', $flexForm, 5, ['path' => 'settings.limit', 'convert' => 'integer']],
            'flexform without the field' => ['flexform', $flexForm, null, ['path' => 'settings.order']],
            'empty flexform' => ['flexform', '', null, ['path' => 'settings.title']],
            'value from a table' => ['map', 25, 'right', ['values' => [0 => 'above', 25 => 'right'], 'default' => 'above']],
            'table keys compared as text' => ['map', '0', 'above', ['values' => [0 => 'above']]],
            'default for a value not in the table' => ['map', 17, 'above', ['values' => [25 => 'right'], 'default' => 'above']],
            'no default leaves the value out' => ['map', 2, null, ['values' => [1 => 'wide']]],
            'table of numbers and booleans' => ['map', 'yes', true, ['values' => ['yes' => true, 'no' => false]]],
            'list from a table' => ['map', 4, ['email', 'phone'], ['values' => [0 => [], 4 => ['email', 'phone']]]],
            'empty list from a table leaves the value out' => ['map', 0, null, ['values' => [0 => [], 4 => ['email', 'phone']]]],
            'list as default' => ['map', 9, ['picture'], ['values' => [1 => ['phone']], 'default' => ['picture']]],
            'text is present' => ['present', '<p>Text</p>', true],
            'empty text is absent' => ['present', '', false],
            'blank text is absent' => ['present', " \n ", false],
            'zero is absent' => ['present', '0', false],
            'number is present' => ['present', 3, true],
            'missing field is absent' => ['present', null, false],
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Test]
    #[DataProvider('conversions')]
    public function converts(string $converter, mixed $value, mixed $expected, array $options = []): void
    {
        self::assertSame($expected, self::convert($converter, $value, $options));
    }

    #[Test]
    public function fixedValuesAndMissingFields(): void
    {
        self::assertSame(
            ['kind' => 'plain', 'headline' => 'Hello'],
            self::map(['header' => 'Hello'], [
                'kind' => new PropertyMapping('kind', null, 'text', [], true, 'plain'),
                'headline' => new PropertyMapping('headline', 'header', 'text'),
                'subline' => new PropertyMapping('subline', 'subheader', 'text'),
            ]),
        );
    }

    #[Test]
    public function registryKnowsConvertersByName(): void
    {
        $registry = BuiltInConverters::registry();

        self::assertSame(['boolean', 'date', 'flexform', 'image', 'imageHeight', 'imageUrl', 'imageWidth', 'images', 'integer', 'lines', 'map', 'number', 'object', 'present', 'siteSetting', 'text'], $registry->names());
        self::assertTrue($registry->has('text'));
        self::assertFalse($registry->has('markdown'));
        $this->expectException(\InvalidArgumentException::class);
        $registry->get('markdown');
    }

    #[Test]
    public function flexformNamesAnotherConverter(): void
    {
        $registry = BuiltInConverters::registry();
        $flexform = $registry->get('flexform');

        self::assertSame([], $flexform->validate(new PropertyMapping('x', 'f', 'flexform', ['path' => 'a', 'convert' => 'integer']), $registry));
        self::assertSame(
            ['the option "convert" names a converter other than "flexform"'],
            $flexform->validate(new PropertyMapping('x', 'f', 'flexform', ['path' => 'a', 'convert' => 'flexform']), $registry),
        );
    }

    #[Test]
    public function mapResultsArePlainValuesOrListsOfThem(): void
    {
        $registry = BuiltInConverters::registry();
        $map = $registry->get('map');
        $validate = static fn(array $options): array => $map->validate(new PropertyMapping('x', 'f', 'map', $options), $registry);

        self::assertSame([], $validate(['values' => [0 => [], 1 => ['phone'], 2 => 'wide', 3 => true], 'default' => ['picture']]));
        self::assertSame(
            ['the results in "values" must be texts, numbers, booleans or lists of them'],
            $validate(['values' => [1 => ['a' => 'phone']]]),
        );
        self::assertSame(
            ['the results in "values" must be texts, numbers, booleans or lists of them'],
            $validate(['values' => [1 => [['phone']]]]),
        );
        self::assertSame(
            ['the option "default" must be a text, number, boolean or a list of them'],
            $validate(['values' => [1 => 'wide'], 'default' => ['a' => 'b']]),
        );
    }

    #[Test]
    public function objectMapsTheSameRecordAndIsNestable(): void
    {
        $object = static fn(array $data): PropertyMapping => new PropertyMapping('object', null, 'object', ['data' => $data]);
        $data = self::map(['title' => 'About us', 'subtitle' => ''], [
            'pageTitle' => $object([
                'headlineH1' => $object(['headline' => new PropertyMapping('headline', 'title', 'text')]),
                'subtitle' => new PropertyMapping('subtitle', 'subtitle', 'text'),
            ]),
            'empty' => $object(['subtitle' => new PropertyMapping('subtitle', 'subtitle', 'text')]),
        ]);

        self::assertSame(['pageTitle' => ['headlineH1' => ['headline' => 'About us']]], $data);
    }
}
