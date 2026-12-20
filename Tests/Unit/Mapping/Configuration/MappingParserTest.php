<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping\Configuration;

use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingParser;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingProblem;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Configuration\SharedDocumentMapping;
use Dwenzel\FortletPublisher\Shared\LabelReader;
use Dwenzel\FortletPublisher\Shared\LabelsSource;
use Dwenzel\FortletPublisher\Shared\SharedSourceRegistry;
use Dwenzel\FortletPublisher\Tests\Unit\Mapping\BuiltInConverters;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class MappingParserTest extends TestCase
{
    private const VALID = <<<'YAML'
        pages:
          default:
            type: page
            slots:
              main: { column: 0 }
          types:
            120:
              type: event
              data:
                start: { field: starttime, as: date, format: date }
              slots:
                main: { column: 0 }
        content:
          types:
            text:
              type: text
              data:
                headline: header
                body: { field: bodytext }
                kind: { value: plain }
            two_columns:
              type: columns
              slots:
                left: { parentField: tx_parent, column: 201 }
                right: { parentField: tx_parent, column: 202 }
            accordion:
              type: accordion
              slots:
                panels:
                  relation: panels
                  type: panel
                  data: { title: title }
            shortcut:
              include: records
        YAML;

    private static function parse(string $yaml): MappingConfiguration
    {
        $sources = new SharedSourceRegistry([new LabelsSource((new \ReflectionClass(LabelReader::class))->newInstanceWithoutConstructor())]);

        return (new MappingParser(BuiltInConverters::registry(), $sources))->parse('mapping.yaml', Yaml::parse($yaml));
    }

    /**
     * @return list<string>
     */
    private static function problems(string $yaml): array
    {
        try {
            self::parse($yaml);
        } catch (InvalidMappingFile $e) {
            self::assertSame('mapping.yaml', $e->mappingFile);

            return array_map(static fn(MappingProblem $problem): string => (string)$problem, $e->problems);
        }
        self::fail('The mapping is expected to be invalid');
    }

    #[Test]
    public function readsAValidMapping(): void
    {
        $mapping = self::parse(self::VALID);

        self::assertSame('event', $mapping->forPageType(120)?->type);
        self::assertSame('page', $mapping->forPageType(1)?->type, 'default for other page types');
        self::assertSame(0, $mapping->forPageType(1)->slots['main']->column);

        $start = $mapping->forPageType('120')?->data['start'];
        self::assertNotNull($start);
        self::assertSame(['starttime', 'date', ['format' => 'date']], [$start->field, $start->converter, $start->options]);

        $text = $mapping->forContentType('text');
        self::assertNotNull($text);
        self::assertSame(['header', 'text'], [$text->data['headline']->field, $text->data['headline']->converter]);
        self::assertTrue($text->data['kind']->fixed);
        self::assertSame('plain', $text->data['kind']->value);

        $columns = $mapping->forContentType('two_columns');
        self::assertSame(['tx_parent', 202], [$columns?->slots['right']->parentField, $columns?->slots['right']->column]);

        $panels = $mapping->forContentType('accordion')?->slots['panels'];
        self::assertSame(['panels', 'panel'], [$panels?->relation, $panels?->itemType]);
        self::assertSame('title', $panels?->data['title']->field);

        self::assertSame('records', $mapping->forContentType('shortcut')?->include);
        self::assertNull($mapping->forContentType('form'));
        self::assertSame(['tx_parent'], $mapping->parentFields());
    }

    #[Test]
    public function emptyFileIsAMappingWithoutTypes(): void
    {
        $mapping = self::parse('');

        self::assertNull($mapping->forPageType(1));
        self::assertNull($mapping->navigation);
    }

    #[Test]
    public function readsTheNavigation(): void
    {
        $mapping = self::parse(<<<'YAML'
            pages:
              navigation:
                title: nav_title
                hidden: { field: nav_hide, as: boolean }
                position: { field: sorting, as: integer }
                section: { value: false }
            YAML);

        self::assertNotNull($mapping->navigation);
        self::assertSame(['title', 'hidden', 'position', 'section'], array_keys($mapping->navigation));
        self::assertEquals(new PropertyMapping('pages.navigation.title', 'nav_title', 'text'), $mapping->navigation['title']);
        self::assertEquals(new PropertyMapping('pages.navigation.hidden', 'nav_hide', 'boolean'), $mapping->navigation['hidden']);
        self::assertSame('integer', $mapping->navigation['position']->converter);
        self::assertTrue($mapping->navigation['section']->fixed);
    }

    #[Test]
    public function navigationKnowsFourPropertiesAndNeedsFields(): void
    {
        self::assertSame([
            'pages.navigation.order: unknown key; allowed: title, hidden, position, section',
            'pages.navigation.hidden.field: a field name is required',
        ], self::problems(<<<'YAML'
            pages:
              navigation:
                order: sorting
                hidden: { as: boolean }
            YAML));
    }

    #[Test]
    public function reportsEveryProblemWithItsLocation(): void
    {
        self::assertSame([
            'colours: unknown key; allowed: pages, content, shared',
            'pages.default.type: a type name of lowercase letters, digits and "-" is required',
            'content.types.text.data.intro.as: there is no converter "markdown"; available: boolean, date, flexform, integer, lines, map, number, object, present, text',
            'content.types.text.data.limit: the option "path" names the FlexForm field',
            'content.types.text.data.day: the converter "date" has no option "style"; options: format',
            'content.types.box.slots.inner: a slot of a content element is fed from a parent field or a relation',
            'content.types.ref: an element that includes others has no type, data or slots of its own',
        ], self::problems(<<<'YAML'
            colours: red
            pages:
              default: { type: Page }
            content:
              types:
                text:
                  type: text
                  data:
                    intro: { field: bodytext, as: markdown }
                    limit: { field: pi_flexform, as: flexform }
                    day: { field: date, as: date, style: long }
                box:
                  type: box
                  slots:
                    inner: { column: 1 }
                ref: { include: records, type: ref }
            YAML));
    }

    #[Test]
    public function pageSlotsNeedAColumn(): void
    {
        self::assertSame(
            ['pages.default.slots.main.column: a column number is required'],
            self::problems("pages:\n  default:\n    type: page\n    slots:\n      main: { column: main }\n"),
        );
    }

    #[Test]
    public function slotsOfRelatedRecordsNeedARelation(): void
    {
        self::assertSame(
            ['content.types.list.slots.entries.slots.sub: a slot of related records is fed from a relation'],
            self::problems(<<<'YAML'
                content:
                  types:
                    list:
                      type: list
                      slots:
                        entries:
                          relation: entries
                          type: entry
                          slots:
                            sub: { parentField: parent }
                YAML),
        );
    }

    #[Test]
    public function rootMustBeAMap(): void
    {
        self::assertSame(['a map of keys and values is expected'], self::problems("- pages\n- content\n"));
    }

    #[Test]
    public function objectsReadNoFieldAndOtherConvertersNeedOne(): void
    {
        $mapping = self::parse(<<<'YAML'
            pages:
              default:
                type: page
                data:
                  pageTitle:
                    as: object
                    data:
                      headlineH1: { as: object, data: { headline: title } }
            YAML);
        $pageTitle = $mapping->defaultPage?->data['pageTitle'] ?? null;

        self::assertInstanceOf(PropertyMapping::class, $pageTitle);
        self::assertNull($pageTitle->field);
        self::assertSame('object', $pageTitle->converter);
        $nested = $pageTitle->option('data');
        self::assertIsArray($nested);
        self::assertInstanceOf(PropertyMapping::class, $nested['headlineH1'] ?? null);
    }

    #[Test]
    public function missingOptionsAndFieldsAreReported(): void
    {
        self::assertSame([
            'content.types.text.data.modifier: the option "values" maps field values to results',
            'content.types.text.data.box: the option "data" lists the properties of the object',
            'content.types.text.data.wrapped.field: the converter "object" reads no field',
            'content.types.text.data.plain.field: a field name is required',
            'content.types.text.data.nested.data.inner: the converter "map" has no option "entries"; options: values, default',
            'content.types.text.data.nested.data.inner: the option "values" maps field values to results',
        ], self::problems(<<<'YAML'
            content:
              types:
                text:
                  type: text
                  data:
                    modifier: { field: imageorient, as: map }
                    box: { as: object }
                    wrapped: { field: header, as: object, data: { title: header } }
                    plain: { as: text }
                    nested: { as: object, data: { inner: { field: layout, as: map, entries: { 1: wide } } } }
            YAML));
    }

    #[Test]
    public function readsSharedDocuments(): void
    {
        $mapping = self::parse(<<<'YAML'
            shared:
              lang:
                as: labels
                files: ['EXT:components/locallang.xlf', 'EXT:site/locallang.xlf']
              site_settings: { as: labels, perLanguage: false, files: ['EXT:site/settings.xlf'] }
            YAML);

        self::assertEquals([
            'lang' => new SharedDocumentMapping('shared.lang', 'lang', 'labels', true, ['files' => ['EXT:components/locallang.xlf', 'EXT:site/locallang.xlf']]),
            'site_settings' => new SharedDocumentMapping('shared.site_settings', 'site_settings', 'labels', false, ['files' => ['EXT:site/settings.xlf']]),
        ], $mapping->shared);
        self::assertSame([], self::parse('')->shared);
    }

    #[Test]
    public function sharedDocumentProblemsAreReported(): void
    {
        self::assertSame([
            'shared.lang.as: there is no source of shared documents "dictionary"; available: labels',
            'shared.my lang: a shared document name of letters, digits, "-" and "_" is required',
            'shared.labels.perLanguage: true or false is expected',
            'shared.labels: the source "labels" has no option "file"; options: files',
            'shared.labels: the option "files" lists one or more translation files',
        ], self::problems(<<<'YAML'
            shared:
              lang: { as: dictionary }
              my lang: { as: labels, files: ['EXT:site/locallang.xlf'] }
              labels: { as: labels, perLanguage: 'no', file: 'EXT:site/locallang.xlf' }
            YAML));
    }
}
