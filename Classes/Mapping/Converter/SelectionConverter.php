<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Selection\SelectionMapping;
use Dwenzel\FortletPublisher\Mapping\SelectionTypeCollector;
use Dwenzel\FortletPublisher\Mapping\Selection\SelectionPart;

/**
 * A selection of pages or items that the target resolves at delivery, built from the element:
 * `pick`, `types`, `filter`, `order`, `limit`, `offset` and `below`. The parser reads the
 * options into a SelectionMapping.
 *
 * A part without a value uses its fallback (`otherwise`); without one, an empty setting does
 * not restrict: the filter, limit, offset or below is left out. Without types, the selection
 * is left out. One type is sent as a text, several as a list; `in` always compares with a
 * list; `below` takes the first id.
 */
final class SelectionConverter extends OptionsConverter implements ReadsNoField
{
    public const OPTION = 'selection';

    public function __construct(
        private readonly ?SelectionTypeCollector $types = null,
    ) {}

    public function name(): string
    {
        return 'selection';
    }

    protected function options(): array
    {
        return [self::OPTION];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        return $property->option(self::OPTION) instanceof SelectionMapping ? [] : ['the options of the selection are missing'];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?array
    {
        $selection = $property->option(self::OPTION);
        if (!$selection instanceof SelectionMapping) {
            return null;
        }
        $ids = null;
        if ($selection->ids !== null) {
            // picked entries: no selection at all when nothing is picked, also with types
            $ids = array_values(array_filter(
                (array)$this->value($selection->ids, $context),
                static fn(mixed $id): bool => is_string($id) && $id !== '',
            ));
            if ($ids === []) {
                return null;
            }
        }
        $types = $selection->types === null ? [] : array_values(array_filter(
            array_map(
                static fn(mixed $type): string => is_scalar($type) ? (string)$type : '',
                (array)$this->value($selection->types, $context),
            ),
            static fn(string $type): bool => $type !== '',
        ));
        if ($types === [] && $ids === null) {
            return null;
        }
        foreach ($types as $type) {
            $this->types?->type($selection->pick === 'items' ? 'item' : 'page', $type);
        }
        $result = ['pick' => $selection->pick];
        if ($types !== []) {
            $result['type'] = count($types) === 1 ? $types[0] : $types;
        }
        if ($ids !== null) {
            $result['ids'] = $ids;
        }
        $filters = [];
        foreach ($selection->filters as $filter) {
            $compared = $this->value($filter->value, $context);
            if ($compared !== null) {
                if ($filter->operator === 'in' && !is_array($compared)) {
                    $compared = [$compared];
                }
                $filters[] = ['property' => $filter->property, $filter->operator => $compared];
            }
        }
        if ($filters !== []) {
            $result['filter'] = $filters;
        }
        if ($selection->order !== []) {
            $result['order'] = $selection->order;
        }
        foreach (['limit' => $selection->limit, 'offset' => $selection->offset] as $key => $part) {
            $number = $part === null ? null : $this->value($part, $context);
            if ($number !== null) {
                $result[$key] = $number;
            }
        }
        $below = $selection->below === null ? null : $this->value($selection->below, $context);
        if (is_array($below)) {
            // one starting point: the first
            $below = $below[array_key_first($below)];
        }
        if ($below !== null) {
            $result['below'] = $below;
        }

        return $result;
    }

    /**
     * The value of a part, or its fallback; null if both are empty.
     */
    private function value(SelectionPart $part, ConversionContext $context): mixed
    {
        $value = $context->mapNested(['value' => $part->mapping])['value'] ?? null;
        if (self::isEmpty($value)) {
            $value = $part->otherwise;
        }

        return self::isEmpty($value) ? null : $value;
    }

    private static function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }
}
