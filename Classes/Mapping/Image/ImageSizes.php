<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Image;

use Dwenzel\FortletPublisher\Mapping\Tca;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\FileProcessingAspect;
use TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantCollection;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\FileType;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Produces the sizes of an image, each once per image whose data is mapped.
 *
 * A size is cut from the image's crop variant and scaled as TYPO3's own image
 * rendering does. It is produced right away, also in backend requests, where TYPO3
 * would otherwise defer it until the address is first requested.
 *
 * - SVG: scaled by TYPO3's SVG processing: the dimensions fitted to the size, the original file
 *   unless a crop area applies
 * - a file that is not an image (a PDF, for example): the file itself, without dimensions
 * - online media in the data of onlineMedia: the platform's preview, scaled by TYPO3's
 *   processing for online media into a JPEG file of the storage; no size without a preview.
 *   With a preview image of the record, that image instead.
 */
final class ImageSizes
{
    private const ASPECT = 'fileProcessing';

    /** @var \WeakMap<CurrentImage, array<string, ?ImageSize>> */
    private \WeakMap $produced;

    public function __construct(
        private readonly Context $context,
    ) {
        $this->produced = new \WeakMap();
    }

    /**
     * @return ?ImageSize null if the image defines no such size or it cannot be produced
     */
    public function size(CurrentImage $image, string $name): ?ImageSize
    {
        if (!isset($image->sizes[$name])) {
            return null;
        }
        $produced = $this->produced[$image] ?? [];
        if (!array_key_exists($name, $produced)) {
            $produced[$name] = $this->produce($image, $image->sizes[$name], $image->cropVariantOf($name));
            $this->produced[$image] = $produced;
        }

        return $produced[$name];
    }

    /**
     * @param array<string, int> $dimensions
     */
    private function produce(CurrentImage $image, array $dimensions, string $cropVariant): ?ImageSize
    {
        if ($image->onlineMedia && $image->preview === null) {
            return $this->preview($image->reference->getOriginalFile(), $dimensions);
        }
        $reference = $image->preview ?? $image->reference;
        $file = $reference->getOriginalFile();
        if ($file->getType() !== FileType::IMAGE->value) {
            return new ImageSize($file, null, null);
        }
        try {
            $processed = $this->process($file, $dimensions, $this->crop($reference, $file, $cropVariant));
        } catch (\Throwable) {
            return null;
        }

        return new ImageSize($processed, self::pixels($processed->getProperty('width')), self::pixels($processed->getProperty('height')));
    }

    /**
     * A size of the preview of an online media file. TYPO3 fetches the platform's preview once
     * and scales it; without a preview, the processed file is the original, which is no image.
     * The quality is given so that a preview already of the size is written to the storage as
     * well, instead of the original being used.
     *
     * @param array<string, int> $dimensions
     */
    private function preview(File $file, array $dimensions): ?ImageSize
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $graphics = is_array($configuration) && is_array($configuration['GFX'] ?? null) ? $configuration['GFX'] : [];
        $quality = MathUtility::forceIntegerInRange($graphics['jpg_quality'] ?? 85, 10, 100, 85);
        try {
            $processed = $this->process($file, [...$dimensions, 'fileExtension' => 'jpg', 'additionalParameters' => '-quality ' . $quality], null);
        } catch (\Throwable) {
            return null;
        }
        if ($processed->usesOriginalFile()) {
            return null;
        }

        return new ImageSize($processed, self::pixels($processed->getProperty('width')), self::pixels($processed->getProperty('height')));
    }

    /**
     * @param array<string, int|string> $dimensions
     */
    private function process(File $file, array $dimensions, mixed $crop): ProcessedFile
    {
        $previous = $this->context->hasAspect(self::ASPECT) ? $this->context->getAspect(self::ASPECT) : null;
        $this->context->setAspect(self::ASPECT, new FileProcessingAspect(false));
        try {
            return Unrestricted::run(
                $file->getStorage(),
                static fn(): ProcessedFile => $file->process(ProcessedFile::CONTEXT_IMAGECROPSCALEMASK, [...$dimensions, 'crop' => $crop]),
            );
        } finally {
            if ($previous !== null) {
                $this->context->setAspect(self::ASPECT, $previous);
            } else {
                $this->context->unsetAspect(self::ASPECT);
            }
        }
    }

    private function crop(FileReference $reference, File $file, string $cropVariant): mixed
    {
        $crop = $reference->getProperty('crop');
        $area = CropVariantCollection::create(is_string($crop) ? $crop : '')->getCropArea($cropVariant);

        return $area->isEmpty() ? null : $area->makeAbsoluteBasedOnFile($file);
    }

    private static function pixels(mixed $value): ?int
    {
        $pixels = Tca::int($value);

        return $pixels > 0 ? $pixels : null;
    }
}
