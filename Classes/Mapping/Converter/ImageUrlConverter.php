<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\FileAddresses;
use Dwenzel\FortletPublisher\Mapping\Image\ImageSize;
use Dwenzel\FortletPublisher\Mapping\Image\ImageSizes;

/**
 * The absolute address of a size of the image, on the file host of the target.
 */
final class ImageUrlConverter extends AbstractImageSizeConverter
{
    public function __construct(
        ImageSizes $sizes,
        private readonly FileAddresses $addresses,
    ) {
        parent::__construct($sizes);
    }

    public function name(): string
    {
        return 'imageUrl';
    }

    protected function value(ImageSize $size, ConversionContext $context): ?string
    {
        return $this->addresses->url($size->file, $context->site, $context->target);
    }
}
