<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping\Configuration;

use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingParser;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingProblem;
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
        return (new MappingParser(BuiltInConverters::registry()))->parse('mapping.yaml', Yaml::parse($yaml));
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
    }

    #[Test]
    public function reportsEveryProblemWithItsLocation(): void
    {
        self::assertSame([
            'colours: unknown key; allowed: pages, content',
            'pages.default.type: a type name of lowercase letters, digits and "-" is required',
            'content.types.text.data.intro.as: there is no converter "markdown"; available: boolean, date, flexform, integer, lines, number, text',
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
}
