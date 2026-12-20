<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\RecordVisibility;
use Dwenzel\FortletPublisher\Mapping\RelationResolver;

/**
 * The records a relation field refers to, as a list of objects in the order
 * of the relation. Option `data`: the properties of each object, in the same
 * form as the data of a type. Records that are not visible are left out.
 */
final class RecordsConverter extends OptionsConverter
{
    public function __construct(
        private readonly RelationResolver $relations,
        private readonly RecordVisibility $visibility,
    ) {}

    public function name(): string
    {
        return 'records';
    }

    protected function options(): array
    {
        return ['data'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $data = $property->option('data');

        return is_array($data) && $data !== [] ? [] : ['the option "data" lists the properties of each related record'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        $properties = array_filter(
            is_array($property->option('data')) ? $property->option('data') : [],
            static fn(mixed $mapping): bool => $mapping instanceof PropertyMapping,
        );
        if ($property->field === null || $properties === []) {
            return [];
        }
        /** @var array<string, PropertyMapping> $properties */
        $objects = [];
        foreach ($this->relations->related($context->table, $context->record, $property->field) as $related) {
            if ($this->visibility->leftOutReason($related['table'], $related['record']) !== null) {
                continue;
            }
            $data = $context->mapData($related['table'], $related['record'], $properties);
            if ($data !== []) {
                $objects[] = $data;
            }
        }

        return $objects;
    }
}
