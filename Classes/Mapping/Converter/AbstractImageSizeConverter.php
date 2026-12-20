<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Image\ImageSize;
use Dwenzel\FortletPublisher\Mapping\Image\ImageSizes;

/**
 * Base of imageUrl, imageWidth and imageHeight: a value of the size named by the
 * option "size" of the image whose data is mapped. Reads no field.
 */
abstract class AbstractImageSizeConverter extends OptionsConverter implements ReadsNoField
{
    public function __construct(
        private readonly ImageSizes $sizes,
    ) {}

    protected function options(): array
    {
        return ['size'];
    }

    abstract protected function value(ImageSize $size, ConversionContext $context): string|int|null;

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): string|int|null
    {
        $name = $property->option('size');
        if ($context->image === null || !is_string($name)) {
            return null;
        }
        $size = $this->sizes->size($context->image, $name);

        return $size === null ? null : $this->value($size, $context);
    }
}
