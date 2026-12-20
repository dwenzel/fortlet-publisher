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

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        return self::sizeName($property) === null ? ['the option "size" names a size of the image'] : [];
    }

    /**
     * Problems of the property in the data of an image with the given sizes, or outside
     * the data of an image (null).
     *
     * @param ?list<string> $sizes
     * @return list<string>
     */
    public function validateInImage(PropertyMapping $property, ?array $sizes): array
    {
        if ($sizes === null) {
            return [sprintf('the converter "%s" is only used in the data of an image', $this->name())];
        }
        $name = self::sizeName($property);
        if ($name === null || in_array($name, $sizes, true)) {
            return [];
        }

        return [$sizes === []
            ? sprintf('the image defines no sizes; the size "%s" is unknown', $name)
            : sprintf('the image has no size "%s"; sizes: %s', $name, implode(', ', $sizes))];
    }

    private static function sizeName(PropertyMapping $property): ?string
    {
        $name = $property->option('size');

        return is_int($name) || (is_string($name) && $name !== '') ? (string)$name : null;
    }

    abstract protected function value(ImageSize $size, ConversionContext $context): string|int|null;

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): string|int|null
    {
        $name = self::sizeName($property);
        if ($context->image === null || $name === null) {
            return null;
        }
        $size = $this->sizes->size($context->image, $name);

        return $size === null ? null : $this->value($size, $context);
    }
}
