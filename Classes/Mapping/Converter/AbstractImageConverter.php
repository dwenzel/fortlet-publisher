<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Image\CurrentImage;
use Dwenzel\FortletPublisher\Mapping\Image\ImageReferences;

/**
 * Base of image and images: the properties of each image are given by the option "data",
 * mapped against its file reference (the reference's values over the file's metadata);
 * imageUrl, imageWidth and imageHeight there give the sizes named by the option "sizes",
 * cut from the crop variant named by "cropVariant".
 */
abstract class AbstractImageConverter extends OptionsConverter
{
    public const DIMENSIONS = ['width', 'height', 'maxWidth', 'maxHeight'];

    public function __construct(
        private readonly ImageReferences $references,
    ) {}

    protected function options(): array
    {
        return ['data', 'sizes', 'cropVariant'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $problems = [];
        $data = $property->option('data');
        if (!is_array($data) || $data === []) {
            $problems[] = 'the option "data" lists the properties of the image';
        }
        $cropVariant = $property->option('cropVariant');
        if ($cropVariant !== null && (!is_string($cropVariant) || $cropVariant === '')) {
            $problems[] = 'the option "cropVariant" names a crop variant of the file reference';
        }
        $sizes = $property->option('sizes');
        if ($sizes === null) {
            return $problems;
        }
        if (!is_array($sizes) || (array_is_list($sizes) && $sizes !== [])) {
            return [...$problems, 'the option "sizes" maps names to sizes, for example { m: { maxWidth: 640 } }'];
        }
        foreach ($sizes as $name => $dimensions) {
            if ($dimensions === null) {
                continue;
            }
            if (!is_array($dimensions)) {
                $problems[] = sprintf('the size "%s" maps dimensions to pixels; dimensions: %s', $name, implode(', ', self::DIMENSIONS));
                continue;
            }
            foreach ($dimensions as $dimension => $pixels) {
                if (!in_array($dimension, self::DIMENSIONS, true)) {
                    $problems[] = sprintf('the size "%s" has no dimension "%s"; dimensions: %s', $name, $dimension, implode(', ', self::DIMENSIONS));
                } elseif (!is_int($pixels) || $pixels <= 0) {
                    $problems[] = sprintf('the dimension "%s" of the size "%s" is a positive whole number of pixels', $dimension, $name);
                }
            }
        }

        return $problems;
    }

    /**
     * The names of the sizes an image property defines, for checking the properties of its data.
     *
     * @return list<string>
     */
    public static function sizeNames(mixed $sizes): array
    {
        return is_array($sizes) ? array_map('strval', array_keys($sizes)) : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function images(PropertyMapping $property, ConversionContext $context, ?int $limit): array
    {
        $properties = array_filter(
            is_array($property->option('data')) ? $property->option('data') : [],
            static fn(mixed $mapping): bool => $mapping instanceof PropertyMapping,
        );
        if ($property->field === null || $properties === []) {
            return [];
        }
        /** @var array<string, PropertyMapping> $properties */
        $sizes = self::sizes($property->option('sizes'));
        $cropVariant = $property->option('cropVariant');
        $cropVariant = is_string($cropVariant) && $cropVariant !== '' ? $cropVariant : 'default';

        $images = [];
        foreach ($this->references->published($context->table, $context->record, $property->field) as $reference) {
            $data = $context->mapImage(new CurrentImage($reference, $sizes, $cropVariant), $properties);
            if ($data !== []) {
                $images[] = $data;
            }
            if ($limit !== null && count($images) >= $limit) {
                break;
            }
        }

        return $images;
    }

    /**
     * @return array<string, array<string, int>>
     */
    private static function sizes(mixed $value): array
    {
        $sizes = [];
        foreach (is_array($value) ? $value : [] as $name => $dimensions) {
            $sizes[(string)$name] = array_filter(
                is_array($dimensions) ? $dimensions : [],
                static fn(mixed $pixels, mixed $key): bool => is_string($key) && is_int($pixels),
                ARRAY_FILTER_USE_BOTH,
            );
        }
        /** @var array<string, array<string, int>> $sizes */
        return $sizes;
    }
}
