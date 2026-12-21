<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * The Fortlet id of the first record that `ids` gives, for example a starting point.
 */
final class IdConverter extends RelatedIdsConverter
{
    public function name(): string
    {
        return 'id';
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        return $this->ids($value, $property, $context)[0] ?? null;
    }
}
