<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Configuration;

use Dwenzel\FortletPublisher\Mapping\Converter\AbstractImageConverter;
use Dwenzel\FortletPublisher\Mapping\PageLifetime;
use Dwenzel\FortletPublisher\Mapping\Converter\AbstractImageSizeConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\AbstractOnlineMediaPropertyConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\ConverterRegistry;
use Dwenzel\FortletPublisher\Mapping\Converter\FileUrlConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\FlexFormConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\ObjectConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\OnlineMediaConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\ReadsNoField;
use Dwenzel\FortletPublisher\Mapping\Converter\SelectionConverter;
use Dwenzel\FortletPublisher\Mapping\Selection\SelectionFilter;
use Dwenzel\FortletPublisher\Mapping\Selection\SelectionMapping;
use Dwenzel\FortletPublisher\Mapping\Selection\SelectionPart;
use Dwenzel\FortletPublisher\Menu\MenuListOptions;
use Dwenzel\FortletPublisher\Menu\MenuListSourceRegistry;
use Dwenzel\FortletPublisher\Shared\SharedSourceRegistry;

/**
 * Reads the content of a mapping file into a MappingConfiguration and
 * reports every problem with its location.
 *
 * ```yaml
 * pages:
 *   default: { type: page, slots: { main: { column: 0 } } }
 *   navigation: { title: nav_title, hidden: { field: nav_hide, as: boolean } }
 *   types:
 *     '120': { type: event, data: { start: { field: starttime, as: date } } }
 *   single:
 *     search: { setting: search.pageId, type: search-results, slots: { main: { column: 0 } } }
 * content:
 *   types:
 *     text: { type: text, data: { headline: header, body: { field: bodytext, as: richtext } } }
 *     two_columns:
 *       type: columns
 *       slots:
 *         left: { parentField: tx_container_parent, column: 201 }
 *     accordion:
 *       type: accordion
 *       slots:
 *         panels: { relation: panels, type: panel, data: { title: title } }
 *     shortcut: { include: records }
 *     contacts:
 *       type: contact-list
 *       slots:
 *         people: { relation: records, independent: true }
 * records:
 *   tx_people: { type: person, publish: withPages, data: { name: name, email: email } }
 * shared:
 *   lang: { as: labels, files: ['EXT:site/Resources/Private/Language/locallang.xlf'] }
 * ```
 */
final class MappingParser
{
    private const TYPE_NAME = '/^[a-z0-9][a-z0-9-]*$/';
    private const DEFAULT_CONVERTER = 'text';
    public const NAVIGATION_PROPERTIES = ['title', 'hidden', 'position', 'section'];
    private const SHARED_NAME = '/^[A-Za-z0-9_-]+$/';
    private const TABLE_NAME = '/^[A-Za-z0-9_]+$/';

    /** @var list<MappingProblem> */
    private array $problems = [];

    /** @var ?list<string> the sizes of the image whose data is parsed; null outside the data of an image */
    private ?array $imageSizes = null;

    /** whether the data of onlineMedia is parsed */
    private bool $inOnlineMedia = false;

    private readonly SharedSourceRegistry $sharedSources;

    private readonly MenuListSourceRegistry $menuSources;

    public function __construct(
        private readonly ConverterRegistry $converters,
        ?SharedSourceRegistry $sharedSources = null,
        ?MenuListSourceRegistry $menuSources = null,
    ) {
        $this->sharedSources = $sharedSources ?? new SharedSourceRegistry([]);
        $this->menuSources = $menuSources ?? new MenuListSourceRegistry([]);
    }

    /**
     * @throws InvalidMappingFile
     */
    public function parse(string $file, mixed $content): MappingConfiguration
    {
        $this->problems = [];
        $this->imageSizes = null;
        $this->inOnlineMedia = false;
        $root = $this->map($content, '');
        $this->unknownKeys($root, ['pages', 'content', 'records', 'shared'], '');

        $pages = $this->map($root['pages'] ?? [], 'pages');
        $this->unknownKeys($pages, ['default', 'types', 'single', 'navigation'], 'pages');
        $default = isset($pages['default']) ? $this->typeMapping($pages['default'], 'pages.default', true) : null;
        $pageTypes = [];
        foreach ($this->map($pages['types'] ?? [], 'pages.types') as $key => $mapping) {
            $pageTypes[(string)$key] = $this->typeMapping($mapping, 'pages.types.' . $key, true);
        }
        $singlePages = [];
        foreach ($this->map($pages['single'] ?? [], 'pages.single') as $name => $mapping) {
            $singlePages[(string)$name] = $this->singlePage((string)$name, $mapping, 'pages.single.' . $name);
        }
        $navigation = null;
        $menus = [];
        if (array_key_exists('navigation', $pages)) {
            $navigation = $this->navigation($pages['navigation']);
            $navigationMap = is_array($pages['navigation']) ? $pages['navigation'] : [];
            foreach ($this->map($navigationMap['menus'] ?? [], 'pages.navigation.menus') as $name => $list) {
                $this->objectKey($name, 'pages.navigation.menus.' . $name);
                $menus[(string)$name] = $this->menuList((string)$name, $list, 'pages.navigation.menus.' . $name);
            }
        }

        $content = $this->map($root['content'] ?? [], 'content');
        $this->unknownKeys($content, ['types'], 'content');
        $contentTypes = [];
        foreach ($this->map($content['types'] ?? [], 'content.types') as $key => $mapping) {
            $contentTypes[(string)$key] = $this->typeMapping($mapping, 'content.types.' . $key, false);
        }

        $records = [];
        foreach ($this->map($root['records'] ?? [], 'records') as $table => $mapping) {
            if (preg_match(self::TABLE_NAME, (string)$table) !== 1) {
                $this->problem('records.' . $table, 'a table name of letters, digits and "_" is required');
            }
            $records[(string)$table] = $this->recordMapping($mapping, 'records.' . $table);
        }

        $shared = [];
        foreach ($this->map($root['shared'] ?? [], 'shared') as $name => $document) {
            $shared[(string)$name] = $this->sharedDocument((string)$name, $document, 'shared.' . $name);
        }

        if ($this->problems !== []) {
            throw new InvalidMappingFile($file, $this->problems);
        }

        return new MappingConfiguration($file, $default, $pageTypes, $contentTypes, $navigation, $shared, $menus, $records, $singlePages);
    }

    /**
     * An entry for one page, named by exactly one of `setting`, a site setting holding its id,
     * and `page`, its id; the other keys are those of a page entry.
     */
    private function singlePage(string $name, mixed $value, string $location): SinglePageMapping
    {
        $entry = $this->map($value, $location);
        $setting = null;
        $page = null;
        if (array_key_exists('setting', $entry) === array_key_exists('page', $entry)) {
            $this->problem($location, 'exactly one of setting and page is required');
        } elseif (array_key_exists('setting', $entry)) {
            if (is_string($entry['setting']) && $entry['setting'] !== '') {
                $setting = $entry['setting'];
            } else {
                $this->problem($location . '.setting', 'a site setting holding a page id is required, such as search.pageId');
            }
        } elseif (is_int($entry['page']) && $entry['page'] > 0) {
            $page = $entry['page'];
        } else {
            $this->problem($location . '.page', 'a page id is required');
        }
        unset($entry['setting'], $entry['page']);

        return new SinglePageMapping($name, $setting, $page, $this->typeMapping($entry, $location, true));
    }

    /**
     * The item type, data and slots of the records of a table. Its slots are fed from relations
     * and embed what they relate; references from one independent item to another are not supported.
     */
    private function recordMapping(mixed $value, string $location): TypeMapping
    {
        $mapping = $this->map($value, $location);
        $this->unknownKeys($mapping, ['type', 'publish', 'data', 'slots'], $location);
        $publish = null;
        if (array_key_exists('publish', $mapping)) {
            $publish = is_string($mapping['publish']) ? RecordPublishing::tryFrom($mapping['publish']) : null;
            if ($publish === null) {
                $this->problem($location . '.publish', 'withPages or own is expected');
            }
        }

        return new TypeMapping(
            $location,
            $this->typeName($mapping['type'] ?? null, $location . '.type'),
            $this->properties($mapping['data'] ?? [], $location . '.data'),
            $this->slots($mapping['slots'] ?? [], $location . '.slots', 'record'),
            null,
            $publish,
        );
    }

    private function sharedDocument(string $name, mixed $value, string $location): SharedDocumentMapping
    {
        if (preg_match(self::SHARED_NAME, $name) !== 1) {
            $this->problem($location, 'a shared document name of letters, digits, "-" and "_" is required');
        }
        $document = $this->map($value, $location);
        $perLanguage = $document['perLanguage'] ?? true;
        if (!is_bool($perLanguage)) {
            $this->problem($location . '.perLanguage', 'true or false is expected');
            $perLanguage = true;
        }
        $source = $document['as'] ?? null;
        unset($document['as'], $document['perLanguage']);
        if (!is_string($source) || !$this->sharedSources->has($source)) {
            $available = $this->sharedSources->names();
            $this->problem($location . '.as', sprintf(
                'there is no source of shared documents "%s"; available: %s',
                is_scalar($source) ? (string)$source : get_debug_type($source),
                $available === [] ? 'none' : implode(', ', $available),
            ));

            return new SharedDocumentMapping($location, $name, '', $perLanguage, $document);
        }
        foreach ($this->sharedSources->get($source)->validate($document) as $problem) {
            $this->problem($location, $problem);
        }

        return new SharedDocumentMapping($location, $name, $source, $perLanguage, $document);
    }

    private function menuList(string $name, mixed $value, string $location): MenuListMapping
    {
        if (trim($name) === '') {
            $this->problem($location, 'a list name is required');
        }
        $list = $this->map($value, $location);
        $source = $list['as'] ?? null;
        unset($list['as']);
        if (!is_string($source) || !$this->menuSources->has($source)) {
            $available = $this->menuSources->names();
            $this->problem($location . '.as', sprintf(
                'there is no source of menu lists "%s"; available: %s',
                is_scalar($source) ? (string)$source : get_debug_type($source),
                $available === [] ? 'none' : implode(', ', $available),
            ));

            return new MenuListMapping($location, $name, '', []);
        }
        $options = new MenuListOptions(
            $list,
            $location,
            fn(mixed $property, string $at): PropertyMapping => $this->property($property, $at),
            function (string $at, string $message): void {
                $this->problem($at, $message);
            },
        );

        return new MenuListMapping($location, $name, $source, $this->menuSources->get($source)->configure($options));
    }

    /**
     * @return array<string, PropertyMapping>
     */
    private function navigation(mixed $value): array
    {
        $navigation = $this->map($value, 'pages.navigation');
        $this->unknownKeys($navigation, [...self::NAVIGATION_PROPERTIES, 'menus'], 'pages.navigation');

        return $this->properties(
            array_intersect_key($navigation, array_flip(self::NAVIGATION_PROPERTIES)),
            'pages.navigation',
        );
    }

    private function typeMapping(mixed $value, string $location, bool $page): TypeMapping
    {
        $mapping = $this->map($value, $location);
        $include = null;
        if ($page) {
            $this->unknownKeys($mapping, ['type', 'data', 'slots', 'cache'], $location);
        } else {
            $this->unknownKeys($mapping, ['type', 'data', 'slots', 'include'], $location);
            if (array_key_exists('include', $mapping)) {
                $include = $this->fieldName($mapping['include'], $location . '.include');
                if (count($mapping) > 1) {
                    $this->problem($location, 'an element that includes others has no type, data or slots of its own');
                }

                return new TypeMapping($location, null, [], [], $include);
            }
        }

        return new TypeMapping(
            $location,
            $this->typeName($mapping['type'] ?? null, $location . '.type'),
            $this->properties($mapping['data'] ?? [], $location . '.data'),
            $this->slots($mapping['slots'] ?? [], $location . '.slots', $page ? 'page' : 'content'),
            maxAge: $page && array_key_exists('cache', $mapping) ? $this->maxAge($mapping['cache'], $location . '.cache') : null,
        );
    }

    /**
     * The lifetime of `cache: { maxAge: <seconds> }` on a page entry.
     */
    private function maxAge(mixed $value, string $location): ?int
    {
        $cache = $this->map($value, $location);
        $this->unknownKeys($cache, ['maxAge'], $location);
        $maxAge = $cache['maxAge'] ?? null;
        if (!is_int($maxAge) || $maxAge < 0 || $maxAge > PageLifetime::MAX) {
            $this->problem($location . '.maxAge', sprintf('a whole number of seconds from 0 to %d is expected', PageLifetime::MAX));

            return null;
        }

        return $maxAge;
    }

    /**
     * @param 'page'|'content'|'relation'|'record' $holder record: a records entry or a slot inside one
     * @return array<string, SlotMapping>
     */
    private function slots(mixed $value, string $location, string $holder): array
    {
        $slots = [];
        foreach ($this->map($value, $location) as $name => $slot) {
            $this->objectKey($name, $location . '.' . $name);
            $slots[(string)$name] = $this->slot($slot, $location . '.' . $name, $holder);
        }

        return $slots;
    }

    /**
     * @param 'page'|'content'|'relation'|'record' $holder
     */
    private function slot(mixed $value, string $location, string $holder): SlotMapping
    {
        $slot = $this->map($value, $location);
        $independent = $slot['independent'] ?? false;
        if (!is_bool($independent)) {
            $this->problem($location . '.independent', 'true or false is expected');
            $independent = false;
        }
        if ($independent && !isset($slot['relation'])) {
            $this->problem($location . '.independent', 'only a slot fed from a relation can refer to independent items');
            $independent = false;
        }
        if ($independent) {
            $this->unknownKeys($slot, ['relation', 'independent'], $location);
            if ($holder === 'record') {
                $this->problem($location . '.independent', 'the slots of independent items cannot refer to independent items');
            }

            return new SlotMapping(
                $location,
                relation: $this->fieldName($slot['relation'], $location . '.relation'),
                independent: true,
            );
        }
        if (isset($slot['relation'])) {
            $this->unknownKeys($slot, ['relation', 'independent', 'type', 'data', 'slots'], $location);

            return new SlotMapping(
                $location,
                relation: $this->fieldName($slot['relation'], $location . '.relation'),
                itemType: $this->typeName($slot['type'] ?? null, $location . '.type'),
                data: $this->properties($slot['data'] ?? [], $location . '.data'),
                slots: $this->slots($slot['slots'] ?? [], $location . '.slots', $holder === 'record' ? 'record' : 'relation'),
            );
        }
        if ($holder === 'relation' || $holder === 'record') {
            $this->problem($location, 'a slot of related records is fed from a relation');

            return new SlotMapping($location);
        }
        if ($holder === 'page') {
            $this->unknownKeys($slot, ['column', 'relation', 'independent', 'type', 'data', 'slots'], $location);

            return new SlotMapping($location, column: $this->column($slot['column'] ?? null, $location . '.column', true));
        }
        $this->unknownKeys($slot, ['parentField', 'column', 'relation', 'independent', 'type', 'data', 'slots'], $location);
        if (!isset($slot['parentField'])) {
            $this->problem($location, 'a slot of a content element is fed from a parent field or a relation');

            return new SlotMapping($location);
        }

        return new SlotMapping(
            $location,
            column: $this->column($slot['column'] ?? null, $location . '.column', false),
            parentField: $this->fieldName($slot['parentField'], $location . '.parentField'),
        );
    }

    /**
     * @return array<string, PropertyMapping>
     */
    private function properties(mixed $value, string $location): array
    {
        $properties = [];
        foreach ($this->map($value, $location) as $name => $property) {
            $this->objectKey($name, $location . '.' . $name);
            $properties[(string)$name] = $this->property($property, $location . '.' . $name);
        }

        return $properties;
    }

    /**
     * @param bool $readsField false for a mapping that converts a value it is given, such as `convert` of `flexform`
     */
    private function property(mixed $value, string $location, bool $readsField = true): PropertyMapping
    {
        if (!$readsField && is_string($value)) {
            $value = ['as' => $value];
        }
        if (is_string($value)) {
            $value = ['field' => $value];
        }
        $property = $this->map($value, $location);
        if (array_key_exists('value', $property)) {
            $this->unknownKeys($property, ['value'], $location);
            if (!$readsField) {
                $this->problem($location, 'a converter is expected, not a fixed value');
            }

            return new PropertyMapping($location, null, self::DEFAULT_CONVERTER, [], true, $property['value']);
        }
        $converter = $property['as'] ?? self::DEFAULT_CONVERTER;
        if (!is_string($converter) || !$this->converters->has($converter)) {
            $this->problem($location . '.as', sprintf(
                'there is no converter "%s"; available: %s',
                is_scalar($converter) ? (string)$converter : get_debug_type($converter),
                implode(', ', $this->converters->names()),
            ));

            return new PropertyMapping($location, null, self::DEFAULT_CONVERTER);
        }
        if (!$readsField) {
            $field = null;
            if (array_key_exists('field', $property)) {
                $this->problem($location . '.field', 'the value is given; no field is read here');
            }
        } elseif ($this->converters->get($converter) instanceof ReadsNoField) {
            $field = null;
            if (array_key_exists('field', $property)) {
                $this->problem($location . '.field', sprintf('the converter "%s" reads no field', $converter));
            }
        } else {
            $field = $this->fieldName($property['field'] ?? null, $location . '.field');
        }
        unset($property['field'], $property['as']);
        $instance = $this->converters->get($converter);
        if (array_key_exists('data', $property)) {
            // nested properties, for converters that map related records or build objects;
            // objects stay in the data of an image, other records leave it
            $outer = $this->imageSizes;
            $outerOnlineMedia = $this->inOnlineMedia;
            $this->imageSizes = match (true) {
                $instance instanceof AbstractImageConverter => AbstractImageConverter::sizeNames($property['sizes'] ?? null),
                $instance instanceof ObjectConverter => $outer,
                default => null,
            };
            $this->inOnlineMedia = match (true) {
                $instance instanceof OnlineMediaConverter => true,
                $instance instanceof ObjectConverter => $outerOnlineMedia,
                default => false,
            };
            try {
                $property['data'] = $this->properties($property['data'], $location . '.data');
            } finally {
                $this->imageSizes = $outer;
                $this->inOnlineMedia = $outerOnlineMedia;
            }
        }
        if ($instance instanceof SelectionConverter) {
            $property = [SelectionConverter::OPTION => $this->selection($property, $location)];
        }
        if ($instance instanceof FlexFormConverter && is_array($property['convert'] ?? null)) {
            // a converter with options for the FlexForm value
            $property['convert'] = $this->property($property['convert'], $location . '.convert', false);
        }
        $mapping = new PropertyMapping($location, $field, $converter, $property);
        $problems = $instance->validate($mapping, $this->converters);
        if ($instance instanceof AbstractImageSizeConverter || $instance instanceof FileUrlConverter) {
            $problems = [...$problems, ...$instance->validateInImage($mapping, $this->imageSizes)];
        }
        if ($instance instanceof AbstractOnlineMediaPropertyConverter) {
            $problems = [...$problems, ...$instance->validateInOnlineMedia($mapping, $this->inOnlineMedia)];
        }
        foreach ($problems as $problem) {
            $this->problem($location, $problem);
        }

        return $mapping;
    }

    /**
     * The options of the converter `selection`. `pick` and `order` are taken as written; the
     * types, ids, limit, offset, below and the values of filters are parts computed from the record.
     * With `ids`, the types are optional and filters, ordering and `below` are not allowed.
     *
     * @param array<array-key, mixed> $options
     */
    private function selection(array $options, string $location): SelectionMapping
    {
        $this->unknownKeys($options, ['pick', 'types', 'ids', 'filter', 'order', 'limit', 'offset', 'below'], $location);
        $pick = $options['pick'] ?? null;
        if (!in_array($pick, SelectionMapping::PICK, true)) {
            $this->problem($location . '.pick', 'pages or items is expected');
            $pick = 'pages';
        }
        $picked = array_key_exists('ids', $options);
        if (!$picked && !array_key_exists('types', $options)) {
            $this->problem($location . '.types', 'the types to pick are required');
        }
        if ($picked) {
            foreach (['filter', 'order', 'below'] as $key) {
                if (array_key_exists($key, $options)) {
                    $this->problem($location . '.' . $key, 'not allowed with ids: picked entries keep their order');
                }
            }
        }
        $filters = [];
        foreach ($this->list($options['filter'] ?? [], $location . '.filter') as $index => $filter) {
            $at = $location . '.filter.' . $index;
            $filter = $this->map($filter, $at);
            $this->unknownKeys($filter, ['property', ...SelectionFilter::OPERATORS], $at);
            $operators = array_values(array_intersect(SelectionFilter::OPERATORS, array_map('strval', array_keys($filter))));
            if (!is_string($filter['property'] ?? null) || $filter['property'] === '') {
                $this->problem($at . '.property', 'the property of the picked content is required');
            }
            if (count($operators) !== 1) {
                $this->problem($at, 'exactly one of equals, in, from, to is expected');
                continue;
            }
            $filters[] = new SelectionFilter(
                is_string($filter['property'] ?? null) ? $filter['property'] : '',
                $operators[0],
                $this->selectionPart($filter[$operators[0]], $at . '.' . $operators[0]),
            );
        }
        $order = [];
        foreach ($this->list($options['order'] ?? [], $location . '.order') as $index => $ordering) {
            $at = $location . '.order.' . $index;
            $ordering = $this->map($ordering, $at);
            $this->unknownKeys($ordering, ['property', 'direction'], $at);
            $property = $ordering['property'] ?? null;
            if (!is_string($property) || $property === '') {
                $this->problem($at . '.property', 'the property to order by is required');
                continue;
            }
            $direction = $ordering['direction'] ?? null;
            if ($direction === null) {
                $order[] = ['property' => $property];
            } elseif ($direction === 'asc' || $direction === 'desc') {
                $order[] = ['property' => $property, 'direction' => $direction];
            } else {
                $this->problem($at . '.direction', 'asc or desc is expected');
            }
        }
        $optional = fn(string $key): ?SelectionPart => array_key_exists($key, $options)
            ? $this->selectionPart($options[$key], $location . '.' . $key)
            : null;

        return new SelectionMapping(
            $pick,
            $picked ? $optional('types') : $this->selectionPart($options['types'] ?? [], $location . '.types'),
            $filters,
            $order,
            $optional('limit'),
            $optional('offset'),
            $optional('below'),
            $optional('ids'),
        );
    }

    /**
     * A part of a selection: a number, a boolean or a list is a fixed value; anything else is a
     * property mapping, with `otherwise` as the value used when it gives none.
     */
    private function selectionPart(mixed $value, string $location): SelectionPart
    {
        $otherwise = null;
        if (is_array($value) && !array_is_list($value) && array_key_exists('otherwise', $value)) {
            $otherwise = $value['otherwise'];
            unset($value['otherwise']);
            if (!self::isPlain($otherwise)) {
                $this->problem($location . '.otherwise', 'a text, number, boolean or a list of them is expected');
                $otherwise = null;
            }
        }
        if (self::isPlain($value) && !is_string($value)) {
            return new SelectionPart(new PropertyMapping($location, null, self::DEFAULT_CONVERTER, [], true, $value), $otherwise);
        }

        return new SelectionPart($this->property($value, $location), $otherwise);
    }

    private static function isPlain(mixed $value): bool
    {
        if (is_array($value)) {
            return array_is_list($value) && array_filter($value, static fn(mixed $entry): bool => !is_scalar($entry)) === [];
        }

        return is_scalar($value);
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value, string $location): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $this->problem($location, 'a list is expected');

            return [];
        }

        return $value;
    }

    private function typeName(mixed $value, string $location): string
    {
        if (!is_string($value) || preg_match(self::TYPE_NAME, $value) !== 1) {
            $this->problem($location, 'a type name of lowercase letters, digits and "-" is required');

            return '';
        }

        return $value;
    }

    private function fieldName(mixed $value, string $location): string
    {
        if (!is_string($value) || $value === '') {
            $this->problem($location, 'a field name is required');

            return '';
        }

        return $value;
    }

    private function column(mixed $value, string $location, bool $required): ?int
    {
        if ($value === null && !$required) {
            return null;
        }
        if (!is_int($value)) {
            $this->problem($location, 'a column number is required');

            return null;
        }

        return $value;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function map(mixed $value, string $location): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            $this->problem($location, 'a map of keys and values is expected');

            return [];
        }

        return $value;
    }

    /**
     * Names of properties, slots and menu lists become keys of JSON objects. Names made only of
     * digits are integer keys in PHP, and arrays keyed 0, 1, … would be sent as JSON lists.
     */
    private function objectKey(int|string $name, string $location): void
    {
        if (is_int($name)) {
            $this->problem($location, 'a name that is not a whole number is required, such as "col1"');
        }
    }

    /**
     * @param array<array-key, mixed> $map
     * @param list<string> $allowed
     */
    private function unknownKeys(array $map, array $allowed, string $location): void
    {
        foreach (array_keys($map) as $key) {
            if (!in_array((string)$key, $allowed, true)) {
                $this->problem(
                    ($location === '' ? '' : $location . '.') . $key,
                    sprintf('unknown key; allowed: %s', implode(', ', $allowed)),
                );
            }
        }
    }

    private function problem(string $location, string $message): void
    {
        $this->problems[] = new MappingProblem($location, $message);
    }
}
