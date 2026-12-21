<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * The Fortlet ids of related records, for example the categories of a page.
 */
final class IdsConverter extends RelatedIdsConverter
{
    public function name(): string
    {
        return 'ids';
    }

    /**
     * @return list<string>
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        return $this->ids($value, $property, $context);
    }
}
