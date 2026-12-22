<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping;

use Dwenzel\FortletPublisher\Client\TypeList;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingParser;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingProblem;
use Dwenzel\FortletPublisher\Mapping\TypeCheck;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class TypeCheckTest extends TestCase
{
    private static function types(): TypeList
    {
        return TypeList::fromSummaries([
            ['kind' => 'page', 'name' => 'page', 'slots' => ['main' => []]],
            ['kind' => 'page', 'name' => 'news', 'slots' => []],
            ['kind' => 'item', 'name' => 'teaser-list', 'slots' => []],
            ['kind' => 'item', 'name' => 'person', 'slots' => []],
        ]);
    }

    #[Test]
    public function selectionOfATypeTheTargetDoesNotKnow(): void
    {
        $page = ['type' => 'page', 'slots' => ['main' => [['type' => 'teaser-list']]]];

        self::assertSame(
            [['pageType', 'event', null]],
            (new TypeCheck())->problems($page, self::types(), [], [['page', 'news'], ['page', 'event'], ['page', 'event']]),
        );
    }

    #[Test]
    public function selectionsOfItemsAreCheckedAgainstItemTypes(): void
    {
        self::assertSame(
            [['itemType', 'news', null]],
            (new TypeCheck())->problems([], self::types(), [['type' => 'teaser-list']], [['item', 'person'], ['item', 'news']]),
            'news is a page type, not an item type',
        );
    }

    #[Test]
    public function documentsWithoutSelectionsAreCheckedAsBefore(): void
    {
        self::assertSame([], (new TypeCheck())->problems(['type' => 'page', 'slots' => ['main' => []]], self::types()));
    }

    #[Test]
    public function mappingCheckCoversTheTypesASelectionCanPick(): void
    {
        $mapping = (new MappingParser(BuiltInConverters::registry()))->parse('mapping.yaml', Yaml::parse(<<<'YAML'
            pages:
              default: { type: page, slots: { main: { column: 0 } } }
            content:
              types:
                teasers:
                  type: teaser-list
                  data:
                    fromFlexForm:
                      as: selection
                      pick: pages
                      types:
                        field: pi_flexform
                        as: flexform
                        path: settings.pageTypes
                        convert: { as: map, list: true, values: { 300: news, 302: event } }
                        otherwise: [news, report]
                    fixed: { as: selection, pick: items, types: [person, place] }
                    computed: { as: selection, pick: pages, types: { field: tx_types } }
                    picked: { as: selection, pick: pages, ids: { field: selected_pages, as: lines } }
                    pickedOfType: { as: selection, pick: pages, types: { value: project }, ids: { field: selected_pages, as: lines } }
                    box:
                      as: object
                      data:
                        nested: { as: selection, pick: pages, types: { value: archive } }
            YAML));

        self::assertSame(
            [
                'content.types.teasers.data.fromFlexForm: the target defines no page type "report"',
                'content.types.teasers.data.fromFlexForm: the target defines no page type "event"',
                'content.types.teasers.data.fixed: the target defines no item type "place"',
                'content.types.teasers.data.pickedOfType: the target defines no page type "project"',
                'content.types.teasers.data.box.data.nested: the target defines no page type "archive"',
            ],
            array_map(static fn(MappingProblem $problem): string => (string)$problem, (new TypeCheck())->mappingProblems($mapping, self::types())),
        );
    }
}
