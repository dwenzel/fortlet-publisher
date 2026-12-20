<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Computes the data of a record from property mappings.
 */
interface DataMapping
{
    /**
     * @param array<string, mixed> $record
     * @param array<string, PropertyMapping> $properties
     * @return array<string, mixed> only properties with a value
     */
    public function map(string $table, array $record, array $properties, Site $site, ?Target $target = null): array;

    /**
     * @param array<string, PropertyMapping> $properties
     * @return array<string, mixed> only properties with a value
     */
    public function mapIn(ConversionContext $context, array $properties): array;

    public function convert(string $converter, mixed $value, PropertyMapping $property, ConversionContext $context): mixed;
}
