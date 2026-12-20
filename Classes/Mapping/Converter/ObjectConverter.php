<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * An object of the properties in the option "data", mapped from the same record. Nestable.
 */
final class ObjectConverter extends OptionsConverter implements ReadsNoField
{
    public function name(): string
    {
        return 'object';
    }

    protected function options(): array
    {
        return ['data'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $data = $property->option('data');

        return is_array($data) && $data !== [] ? [] : ['the option "data" lists the properties of the object'];
    }

    /**
     * @return array<string, mixed> empty if no property has a value, which leaves the object out
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        $properties = array_filter(
            is_array($property->option('data')) ? $property->option('data') : [],
            static fn(mixed $mapping): bool => $mapping instanceof PropertyMapping,
        );
        /** @var array<string, PropertyMapping> $properties */
        return $properties === [] ? [] : $context->mapData($context->table, $context->record, $properties);
    }
}
