<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Image\CurrentImage;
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
        public ?CurrentImage $image = null,
    ) {}

    /**
     * Converts a value with another converter, for example a value read from a FlexForm.
     */
    public function convert(string $converter, mixed $value, PropertyMapping $property): mixed
    {
        return $this->dataMapping->convert($converter, $value, $property, $this);
    }

    /**
     * Converts a value by a property mapping of its own, with that mapping's converter and options.
     */
    public function convertBy(PropertyMapping $property, mixed $value): mixed
    {
        return $property->fixed ? $property->value : $this->dataMapping->convert($property->converter, $value, $property, $this);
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

    /**
     * Maps further properties of the same record, keeping the image whose data is mapped,
     * for example to shape data into objects.
     *
     * @param array<string, PropertyMapping> $properties
     * @return array<string, mixed>
     */
    public function mapNested(array $properties): array
    {
        return $this->dataMapping->mapIn($this, $properties);
    }

    /**
     * Maps the data of an image against its file reference (the reference's values over the
     * file's metadata), with the image in the context.
     *
     * @param array<string, PropertyMapping> $properties
     * @return array<string, mixed>
     */
    public function mapImage(CurrentImage $image, array $properties): array
    {
        return $this->dataMapping->mapIn(
            new self('sys_file_reference', $image->reference->getProperties(), $this->site, $this->dataMapping, $this->target, $image),
            $properties,
        );
    }
}
