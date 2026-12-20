<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * A list with an object for each published file reference of a field, in their order;
 * see AbstractImageConverter.
 */
final class ImagesConverter extends AbstractImageConverter
{
    public function name(): string
    {
        return 'images';
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        return $this->images($property, $context, null);
    }
}
