<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Image;

use TYPO3\CMS\Core\Resource\FileReference;

/**
 * The image whose data is being mapped: the file reference, the sizes the mapping
 * defines for it and the crop variant they are cut from.
 *
 * For online media (a video on a platform), the sizes are made from the platform's preview,
 * or from the image in $preview when the mapping names one.
 */
final readonly class CurrentImage
{
    /**
     * @param array<string, array<string, int>> $sizes dimensions by size name
     * @param array<string, string> $cropVariants crop variants of single sizes, by size name
     */
    public function __construct(
        public FileReference $reference,
        public array $sizes,
        public string $cropVariant = 'default',
        public array $cropVariants = [],
        public bool $onlineMedia = false,
        public ?FileReference $preview = null,
    ) {}

    public function cropVariantOf(string $size): string
    {
        return $this->cropVariants[$size] ?? $this->cropVariant;
    }
}
