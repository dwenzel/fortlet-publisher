<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\MappingParser;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\DataMapper;
use Dwenzel\FortletPublisher\Tests\Unit\Mapping\BuiltInConverters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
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
            'flexform value converted with options' => ['flexform', $flexForm, ['five'], ['path' => 'settings.limit', 'convert' => new PropertyMapping('value.convert', null, 'map', ['values' => [5 => 'five'], 'list' => true])]],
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
            'list of values' => ['map', '302, 300,999', ['event', 'news'], ['values' => [300 => 'news', 302 => 'event'], 'list' => true]],
            'list of values with default' => ['map', '302,999', ['event', 'other'], ['values' => [302 => 'event'], 'default' => 'other', 'list' => true]],
            'list of values that already is a list' => ['map', ['300', 302], ['news', 'event'], ['values' => [300 => 'news', 302 => 'event'], 'list' => true]],
            'list of values with list entries' => ['map', '1,2', ['a', 'b', 'c'], ['values' => [1 => ['a', 'b'], 2 => 'c'], 'list' => true]],
            'list of values without entries leaves the value out' => ['map', '999', null, ['values' => [300 => 'news'], 'list' => true]],
            'empty list of values leaves the value out' => ['map', '', null, ['values' => [300 => 'news'], 'list' => true]],
            'without list the value is looked up whole' => ['map', '302,300', null, ['values' => [300 => 'news', 302 => 'event']]],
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

        self::assertSame(['boolean', 'contentAnchor', 'date', 'embedUrl', 'file', 'fileSize', 'fileUrl', 'files', 'firstText', 'flags', 'flexform', 'htmlText', 'id', 'ids', 'image', 'imageHeight', 'imageUrl', 'imageWidth', 'images', 'integer', 'joinedList', 'lines', 'map', 'mediaId', 'mediaPlatform', 'number', 'object', 'onlineMedia', 'present', 'selection', 'siteSetting', 'text'], $registry->names());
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
        self::assertSame([], $validate(['values' => [1 => 'wide'], 'list' => true]));
        self::assertSame(['the option "list" is true or false'], $validate(['values' => [1 => 'wide'], 'list' => 'yes']));
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $options
     */
    private static function selection(array $record, array $options): mixed
    {
        $yaml = Yaml::dump(['content' => ['types' => ['list' => ['type' => 'list', 'data' => ['entries' => ['as' => 'selection', ...$options]]]]]]);
        $mapping = (new MappingParser(BuiltInConverters::registry()))->parse('mapping.yaml', Yaml::parse($yaml));

        return self::map($record, $mapping->contentTypes['list']->data)['entries'] ?? null;
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, mixed}>
     */
    public static function selections(): array
    {
        $flexForm = static fn(array $fields): string => '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="sDEF"><language index="lDEF">'
            . implode('', array_map(
                static fn(string $name, string $value): string => sprintf('<field index="%s"><value index="vDEF">%s</value></field>', $name, $value),
                array_keys($fields),
                $fields,
            ))
            . '</language></sheet></data></T3FlexForms>';
        $fromFlexForm = static fn(string $path, mixed $convert = 'text'): array => ['field' => 'pi_flexform', 'as' => 'flexform', 'path' => $path, 'convert' => $convert];
        $types = ['convert' => ['as' => 'map', 'list' => true, 'values' => [300 => 'news', 302 => 'event']]];
        $limit = [...$fromFlexForm('settings.maxItems', 'integer'), 'otherwise' => 6];

        return [
            'latest news pages' => [
                [],
                ['pick' => 'pages', 'types' => ['value' => 'news'], 'order' => [['property' => 'sortDate', 'direction' => 'desc']], 'limit' => 3],
                ['pick' => 'pages', 'type' => 'news', 'order' => [['property' => 'sortDate', 'direction' => 'desc']], 'limit' => 3],
            ],
            'several types' => [
                [],
                ['pick' => 'items', 'types' => ['news', 'event']],
                ['pick' => 'items', 'type' => ['news', 'event']],
            ],
            'limit from a flexform' => [
                ['pi_flexform' => $flexForm(['settings.maxItems' => '3'])],
                ['pick' => 'pages', 'types' => ['news'], 'limit' => $limit],
                ['pick' => 'pages', 'type' => 'news', 'limit' => 3],
            ],
            'empty limit uses the fallback' => [
                ['pi_flexform' => $flexForm(['settings.maxItems' => ''])],
                ['pick' => 'pages', 'types' => ['news'], 'limit' => $limit],
                ['pick' => 'pages', 'type' => 'news', 'limit' => 6],
            ],
            'types from a list of page types' => [
                ['pi_flexform' => $flexForm(['settings.pageTypes' => '302'])],
                ['pick' => 'pages', 'types' => [...$fromFlexForm('settings.pageTypes'), ...$types, 'otherwise' => ['news', 'event']]],
                ['pick' => 'pages', 'type' => 'event'],
            ],
            'no page types use the fallback' => [
                ['pi_flexform' => $flexForm(['settings.pageTypes' => ''])],
                ['pick' => 'pages', 'types' => [...$fromFlexForm('settings.pageTypes'), ...$types, 'otherwise' => ['news', 'event']]],
                ['pick' => 'pages', 'type' => ['news', 'event']],
            ],
            'teaser list of picked pages' => [
                ['picked' => "id-12\nid-7\nid-30"],
                ['pick' => 'pages', 'ids' => ['field' => 'picked', 'as' => 'lines']],
                ['pick' => 'pages', 'ids' => ['id-12', 'id-7', 'id-30']],
            ],
            'one picked page' => [
                ['picked' => 'id-12'],
                ['pick' => 'pages', 'ids' => ['field' => 'picked', 'as' => 'lines'], 'limit' => 1],
                ['pick' => 'pages', 'ids' => ['id-12'], 'limit' => 1],
            ],
            'picked pages of a type' => [
                ['picked' => 'id-12'],
                ['pick' => 'pages', 'types' => ['value' => 'project'], 'ids' => ['field' => 'picked', 'as' => 'lines']],
                ['pick' => 'pages', 'type' => 'project', 'ids' => ['id-12']],
            ],
            'nothing picked' => [
                ['picked' => ''],
                ['pick' => 'pages', 'ids' => ['field' => 'picked', 'as' => 'lines']],
                null,
            ],
            'nothing picked, with a type' => [
                ['picked' => ''],
                ['pick' => 'pages', 'types' => ['value' => 'article'], 'ids' => ['field' => 'picked', 'as' => 'lines']],
                null,
            ],
            'no types leave the selection out' => [
                ['pi_flexform' => $flexForm(['settings.pageTypes' => ''])],
                ['pick' => 'pages', 'types' => [...$fromFlexForm('settings.pageTypes'), ...$types]],
                null,
            ],
            'filters, empty ones left out' => [
                ['pi_flexform' => $flexForm(['settings.categories' => '', 'settings.kind' => 'report']), 'starttime' => 1803889800],
                ['pick' => 'pages', 'types' => ['news'], 'filter' => [
                    ['property' => 'categories', 'in' => $fromFlexForm('settings.categories', ['as' => 'lines'])],
                    ['property' => 'kind', 'equals' => $fromFlexForm('settings.kind')],
                    ['property' => 'sortDate', 'from' => ['field' => 'starttime', 'as' => 'date', 'format' => 'date']],
                    ['property' => 'region', 'equals' => ['field' => 'region', 'otherwise' => 'north']],
                    ['property' => 'topic', 'in' => $fromFlexForm('settings.kind')],
                ]],
                ['pick' => 'pages', 'type' => 'news', 'filter' => [
                    ['property' => 'kind', 'equals' => 'report'],
                    ['property' => 'sortDate', 'from' => '2027-03-01'],
                    ['property' => 'region', 'equals' => 'north'],
                    ['property' => 'topic', 'in' => ['report']],
                ]],
            ],
            'empty limit, offset and below are left out' => [
                ['pi_flexform' => $flexForm([])],
                ['pick' => 'pages', 'types' => ['news'], 'limit' => $fromFlexForm('settings.maxItems', 'integer'), 'offset' => $fromFlexForm('settings.offset', 'integer'), 'below' => $fromFlexForm('settings.startingpoint')],
                ['pick' => 'pages', 'type' => 'news'],
            ],
            'offset' => [
                [],
                ['pick' => 'pages', 'types' => ['news'], 'offset' => 2],
                ['pick' => 'pages', 'type' => 'news', 'offset' => 2],
            ],
            'below takes the first of several' => [
                [],
                ['pick' => 'pages', 'types' => ['news'], 'below' => ['value' => ['first', 'second']]],
                ['pick' => 'pages', 'type' => 'news', 'below' => 'first'],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $options
     */
    #[Test]
    #[DataProvider('selections')]
    public function selectionsAreBuiltFromTheElement(array $record, array $options, mixed $expected): void
    {
        self::assertSame($expected, self::selection($record, $options));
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

    /**
     * @return array<string, array{mixed, mixed}>
     */
    public static function plainTexts(): array
    {
        return [
            'teaser text with markup' => ['<p>Emissions of CO<sub>2</sub> &amp; methane</p>', 'Emissions of CO2 & methane'],
            'only markup' => ['<p>&nbsp;</p>', null],
            'paragraphs and breaks separate words' => ["<p>First</p><p>second<br>third</p>\n<ul><li>a</li><li>b</li></ul>", 'First second third a b'],
            'plain text stays' => ['  Plain   text ', 'Plain text'],
        ];
    }

    #[Test]
    #[DataProvider('plainTexts')]
    public function plainTextFromMarkup(mixed $value, ?string $expected): void
    {
        $data = self::map(['teaser_text' => $value], ['text' => new PropertyMapping('text', 'teaser_text', 'text', ['stripTags' => true])]);

        self::assertSame($expected, $data['text'] ?? null);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, mixed}>
     */
    public static function flags(): array
    {
        $values = ['no_image' => ['picture', 'eventDate'], 'no_text' => 'text'];

        return [
            'two fields set' => [['no_image' => 1, 'no_text' => 1], $values, ['picture', 'eventDate', 'text']],
            'one field set' => [['no_image' => 0, 'no_text' => '1'], $values, ['text']],
            'no field set' => [['no_image' => 0, 'no_text' => ''], $values, null],
            'missing fields' => [[], $values, null],
            'entries without repeats' => [['a' => 1, 'b' => 1], ['a' => ['x', 'y'], 'b' => ['y', 'z']], ['x', 'y', 'z']],
            'order of values' => [['a' => 1, 'b' => 1], ['b' => 'second', 'a' => 'first'], ['second', 'first']],
        ];
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $values
     */
    #[Test]
    #[DataProvider('flags')]
    public function flagsCollectTheEntriesOfFieldsThatAreSet(array $record, array $values, mixed $expected): void
    {
        $data = self::map($record, ['hide' => new PropertyMapping('hide', null, 'flags', ['values' => $values])]);

        self::assertSame($expected, $data['hide'] ?? null);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, mixed}>
     */
    public static function datesWithTimes(): array
    {
        $winter = mktime(0, 0, 0, 3, 12, 2027);
        $summer = mktime(0, 0, 0, 7, 12, 2027);
        $next = mktime(0, 0, 0, 3, 13, 2027);
        $time = ['time' => 'start_time'];
        $end = ['time' => 'end_time', 'fallback' => 'start_date'];

        return [
            'date with a time of day' => [['date' => $winter, 'start_time' => 36000], $time, '2027-03-12T10:00:00+01:00'],
            'offset of summer time' => [['date' => $summer, 'start_time' => 36000], $time, '2027-07-12T10:00:00+02:00'],
            'native date' => [['date' => '2027-03-12', 'start_time' => 36000], $time, '2027-03-12T10:00:00+01:00'],
            'time as text' => [['date' => $winter, 'start_time' => '37800'], $time, '2027-03-12T10:30:00+01:00'],
            'time not set' => [['date' => $winter, 'start_time' => 0], $time, null],
            'time empty' => [['date' => $winter, 'start_time' => ''], $time, null],
            'time missing' => [['date' => $winter], $time, null],
            'time of a day or more' => [['date' => $winter, 'start_time' => 86400], $time, null],
            'no date' => [['date' => 0, 'start_time' => 36000], $time, null],
            'end time on the start date' => [['date' => 0, 'start_date' => $winter, 'end_time' => 43200], $end, '2027-03-12T12:00:00+01:00'],
            'own date given' => [['date' => $next, 'start_date' => $winter, 'end_time' => 43200], $end, '2027-03-13T12:00:00+01:00'],
            'neither date given' => [['date' => 0, 'start_date' => 0, 'end_time' => 43200], $end, null],
            'fallback without time' => [['date' => 0, 'start_date' => $winter], ['fallback' => 'start_date', 'format' => 'date'], '2027-03-12'],
        ];
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $options
     */
    #[Test]
    #[DataProvider('datesWithTimes')]
    public function datesTakeTheTimeAndFallbackFromOtherFields(array $record, array $options, mixed $expected): void
    {
        $data = self::map($record, ['value' => new PropertyMapping('value', 'date', 'date', $options)]);

        self::assertSame($expected, $data['value'] ?? null);
    }
}
