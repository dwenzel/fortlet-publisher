<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Client\TypeList;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingProblem;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Configuration\SlotMapping;
use Dwenzel\FortletPublisher\Mapping\Configuration\TypeMapping;
use Dwenzel\FortletPublisher\Mapping\Converter\SelectionConverter;
use Dwenzel\FortletPublisher\Mapping\Selection\SelectionMapping;
use Dwenzel\FortletPublisher\Mapping\Selection\SelectionPart;

/**
 * Compares the types and slots a page document uses with those a target defines.
 */
final class TypeCheck
{
    /**
     * Each problem once, as [kind, name, holder type]: kind is "pageType",
     * "itemType" or "slot"; the holder type is set for slots only.
     *
     * @param array<string, mixed> $document a page; one without a type is not checked
     * @param list<array<string, mixed>> $items independent items sent with the document, or on their own
     * @param list<array{'page'|'item', string}> $selectionTypes the types the selections of the documents pick
     * @return list<array{string, string, ?string}>
     */
    public function problems(array $document, TypeList $types, array $items = [], array $selectionTypes = []): array
    {
        $problems = [];
        $type = $document['type'] ?? null;
        if (is_string($type)) {
            if (!$types->has('page', $type)) {
                $problems[] = ['pageType', $type, null];
            } else {
                $this->slots('page', $type, $document, $types, $problems);
            }
            $this->items($document, $types, $problems);
        }
        $this->items(['slots' => ['' => $items]], $types, $problems);
        foreach ($selectionTypes as [$kind, $selected]) {
            if (!$types->has($kind, $selected)) {
                $problems[] = [$kind . 'Type', $selected, null];
            }
        }

        return array_values(array_unique($problems, SORT_REGULAR));
    }

    /**
     * @param array<string, mixed> $holder
     * @param list<array{string, string, ?string}> $problems
     */
    private function slots(string $kind, string $type, array $holder, TypeList $types, array &$problems): void
    {
        foreach (array_keys(is_array($holder['slots'] ?? null) ? $holder['slots'] : []) as $slot) {
            if (!$types->hasSlot($kind, $type, (string)$slot)) {
                $problems[] = ['slot', (string)$slot, $type];
            }
        }
    }

    /**
     * @param array<array-key, mixed> $holder
     * @param list<array{string, string, ?string}> $problems
     */
    private function items(array $holder, TypeList $types, array &$problems): void
    {
        foreach (is_array($holder['slots'] ?? null) ? $holder['slots'] : [] as $entries) {
            foreach (is_array($entries) ? $entries : [] as $item) {
                $type = is_array($item) ? ($item['type'] ?? null) : null;
                if (!is_array($item) || !is_string($type)) {
                    continue;
                }
                if (!$types->has('item', $type)) {
                    $problems[] = ['itemType', $type, null];
                } else {
                    /** @var array<string, mixed> $item */
                    $this->slots('item', $type, $item, $types, $problems);
                }
                $this->items($item, $types, $problems);
            }
        }
    }

    /**
     * Every page type, item type and slot of a mapping the target does not define, including the
     * types a selection can pick: its fixed types, the `values` of a `map` its types come from
     * (also as `convert` of a `flexform`) and its fallback. Types computed otherwise are checked
     * when a document is published.
     *
     * @return list<MappingProblem>
     */
    public function mappingProblems(MappingConfiguration $mapping, TypeList $types): array
    {
        $problems = [];
        $pageMappings = $mapping->pageTypes;
        if ($mapping->defaultPage !== null) {
            $pageMappings = ['default' => $mapping->defaultPage, ...$pageMappings];
        }
        foreach ($mapping->singlePages as $name => $single) {
            $pageMappings['single.' . $name] = $single->mapping;
        }
        foreach ($pageMappings as $typeMapping) {
            $this->checkType('page', $typeMapping, $types, $problems);
        }
        foreach ($mapping->contentTypes as $typeMapping) {
            if ($typeMapping->include === null) {
                $this->checkType('item', $typeMapping, $types, $problems);
            }
        }
        foreach ($mapping->records as $typeMapping) {
            $this->checkType('item', $typeMapping, $types, $problems);
        }
        $properties = $mapping->navigation ?? [];
        foreach ([...array_values($pageMappings), ...array_values($mapping->contentTypes), ...array_values($mapping->records)] as $typeMapping) {
            $properties = [...array_values($properties), ...array_values($typeMapping->data), ...$this->slotProperties($typeMapping->slots)];
        }
        $this->checkSelections($properties, $types, $problems);

        return $problems;
    }

    /**
     * @param list<MappingProblem> $problems
     */
    private function checkType(string $kind, TypeMapping $typeMapping, TypeList $types, array &$problems): void
    {
        $this->checkSlots($kind, (string)$typeMapping->type, $typeMapping->location . '.type', $typeMapping->slots, $types, $problems);
    }

    /**
     * @param array<string, SlotMapping> $slots
     * @param list<MappingProblem> $problems
     */
    private function checkSlots(string $kind, string $type, string $location, array $slots, TypeList $types, array &$problems): void
    {
        if (!$types->has($kind, $type)) {
            $problems[] = new MappingProblem($location, sprintf('the target defines no %s type "%s"', $kind, $type));

            return;
        }
        foreach ($slots as $name => $slot) {
            if (!$types->hasSlot($kind, $type, $name)) {
                $problems[] = new MappingProblem($slot->location, sprintf('the %s type "%s" has no slot "%s"', $kind, $type, $name));
            }
            if ($slot->relation !== null && !$slot->independent) {
                $this->checkSlots('item', (string)$slot->itemType, $slot->location . '.type', $slot->slots, $types, $problems);
            }
        }
    }

    /**
     * @param array<string, SlotMapping> $slots
     * @return list<PropertyMapping>
     */
    private function slotProperties(array $slots): array
    {
        $properties = [];
        foreach ($slots as $slot) {
            $properties = [...$properties, ...array_values($slot->data), ...$this->slotProperties($slot->slots)];
        }

        return $properties;
    }

    /**
     * @param array<array-key, mixed> $properties
     * @param list<MappingProblem> $problems
     */
    private function checkSelections(array $properties, TypeList $types, array &$problems): void
    {
        foreach ($properties as $property) {
            if (!$property instanceof PropertyMapping) {
                continue;
            }
            $data = $property->option('data');
            if (is_array($data)) {
                // nested properties: objects, related records, images
                $this->checkSelections($data, $types, $problems);
            }
            $selection = $property->option(SelectionConverter::OPTION);
            if ($property->converter !== 'selection' || !$selection instanceof SelectionMapping) {
                continue;
            }
            if ($selection->types === null) {
                // picked entries of any type
                continue;
            }
            $kind = $selection->pick === 'items' ? 'item' : 'page';
            foreach (self::possibleTypes($selection->types) as $type) {
                if (!$types->has($kind, $type)) {
                    $problems[] = new MappingProblem($property->location, sprintf('the target defines no %s type "%s"', $kind, $type));
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    private static function possibleTypes(SelectionPart $part): array
    {
        $mapping = $part->mapping;
        $convert = $mapping->option('convert');
        if ($mapping->converter === 'flexform' && $convert instanceof PropertyMapping) {
            $mapping = $convert;
        }
        $candidates = [$part->otherwise];
        if ($mapping->fixed) {
            $candidates[] = $mapping->value;
        } elseif ($mapping->converter === 'map') {
            $values = $mapping->option('values');
            $candidates = [...$candidates, ...(is_array($values) ? array_values($values) : []), $mapping->option('default')];
        }
        $names = [];
        foreach ($candidates as $candidate) {
            foreach (is_array($candidate) ? $candidate : [$candidate] as $name) {
                if (is_scalar($name) && (string)$name !== '') {
                    $names[(string)$name] = true;
                }
            }
        }

        return array_map('strval', array_keys($names));
    }
}
