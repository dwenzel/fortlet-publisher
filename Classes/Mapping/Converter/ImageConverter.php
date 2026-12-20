<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * An object for the first published file reference of a field; see AbstractImageConverter.
 */
final class ImageConverter extends AbstractImageConverter
{
    public function name(): string
    {
        return 'image';
    }

    /**
     * @return array<string, mixed> empty if there is no published reference, which leaves the image out
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        return $this->images($property, $context, 1)[0] ?? [];
    }
}
