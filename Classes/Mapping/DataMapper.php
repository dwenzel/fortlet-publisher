<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Converter\ConversionContext;
use Dwenzel\FortletPublisher\Mapping\Converter\ConverterRegistry;
use Dwenzel\FortletPublisher\Mapping\Converter\DataMapping;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Computes the data of a record from property mappings. Properties without
 * a value (null, "" or an empty list) are left out.
 */
final readonly class DataMapper implements DataMapping
{
    public function __construct(
        private ConverterRegistry $converters,
    ) {}

    public function map(string $table, array $record, array $properties, Site $site, ?Target $target = null): array
    {
        return $this->mapIn(new ConversionContext($table, $record, $site, $this, $target), $properties);
    }

    public function mapIn(ConversionContext $context, array $properties): array
    {
        $record = $context->record;
        $data = [];
        foreach ($properties as $name => $property) {
            $value = $property->fixed
                ? $property->value
                : $this->convert(
                    $property->converter,
                    $property->field === null ? null : ($record[$property->field] ?? null),
                    $property,
                    $context,
                );
            if ($value !== null && $value !== '' && $value !== []) {
                $data[$name] = $value;
            }
        }

        return $data;
    }

    public function convert(string $converter, mixed $value, PropertyMapping $property, ConversionContext $context): mixed
    {
        return $this->converters->get($converter)->convert($value, $property, $context);
    }
}
