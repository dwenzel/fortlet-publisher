<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The record a property is computed for, and access to the mapping for
 * converters that need other converters or map related records.
 */
final readonly class ConversionContext
{
    /**
     * @param array<string, mixed> $record
     */
    public function __construct(
        public string $table,
        public array $record,
        public Site $site,
        private DataMapping $dataMapping,
        public ?Target $target = null,
    ) {}

    /**
     * Converts a value with another converter, for example a value read from a FlexForm.
     */
    public function convert(string $converter, mixed $value, PropertyMapping $property): mixed
    {
        return $this->dataMapping->convert($converter, $value, $property, $this);
    }

    /**
     * Data of another record by the given property mappings.
     *
     * @param array<string, mixed> $record
     * @param array<string, PropertyMapping> $properties
     * @return array<string, mixed>
     */
    public function mapData(string $table, array $record, array $properties): array
    {
        return $this->dataMapping->map($table, $record, $properties, $this->site, $this->target);
    }
}
