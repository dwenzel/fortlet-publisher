<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * A list with an object for each published file reference, as `images`, for files that are not shown as images, such as documents; see AbstractImageConverter.
 */
final class FilesConverter extends AbstractImageConverter
{
    public function name(): string
    {
        return 'files';
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        return $this->images($property, $context, null);
    }
}
