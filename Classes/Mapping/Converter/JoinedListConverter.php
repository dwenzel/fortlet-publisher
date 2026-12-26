<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * One list of the lists that the properties in `data` give, in their order, for a template that
 * loops over values from several fields. The names in `data` only order the parts; a part
 * that gives no list adds nothing. No value when the list is empty.
 */
final class JoinedListConverter extends OptionsConverter implements ReadsNoField
{
    public function name(): string
    {
        return 'joinedList';
    }

    protected function options(): array
    {
        return ['data'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $data = $property->option('data');

        return is_array($data) && count($data) >= 2 ? [] : ['the option "data" has at least two properties that give lists'];
    }

    /**
     * @return list<mixed>|null
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?array
    {
        $parts = array_filter(
            is_array($property->option('data')) ? $property->option('data') : [],
            static fn(mixed $mapping): bool => $mapping instanceof PropertyMapping,
        );
        /** @var array<string, PropertyMapping> $parts */
        $list = [];
        foreach ($parts === [] ? [] : $context->mapNested($parts) as $part) {
            if (is_array($part) && array_is_list($part)) {
                array_push($list, ...$part);
            }
        }

        return $list === [] ? null : $list;
    }
}
