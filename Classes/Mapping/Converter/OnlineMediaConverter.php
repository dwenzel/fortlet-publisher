<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\FileUsageCollector;
use Dwenzel\FortletPublisher\Mapping\Image\CurrentImage;
use Dwenzel\FortletPublisher\Mapping\Image\ImageReferences;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\FileType;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperRegistry;

/**
 * The first published reference of a field whose file is a video on a platform TYPO3 has an
 * online media helper for (YouTube, Vimeo, ...). "platforms" limits them to the listed
 * platforms. In its data, imageUrl, imageWidth and imageHeight give sizes of the platform's
 * preview, or of the first image of the field named by "previewField"; embedUrl, mediaId and
 * mediaPlatform describe the video.
 */
final class OnlineMediaConverter extends AbstractImageConverter
{
    public function __construct(
        ImageReferences $references,
        FileUsageCollector $usage,
        private readonly OnlineMediaHelperRegistry $helpers,
    ) {
        parent::__construct($references, $usage);
    }

    public function name(): string
    {
        return 'onlineMedia';
    }

    protected function options(): array
    {
        return ['data', 'sizes', 'cropVariant', 'platforms', 'previewField'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $problems = parent::validateOptions($property, $converters);
        $platforms = $property->option('platforms');
        if ($platforms !== null && (
            !is_array($platforms) || $platforms === [] || !array_is_list($platforms)
            || array_filter($platforms, static fn(mixed $platform): bool => !is_string($platform) || $platform === '') !== []
        )) {
            $problems[] = 'the option "platforms" lists names of online media platforms, for example [youtube, vimeo]';
        }
        $previewField = $property->option('previewField');
        if ($previewField !== null && (!is_string($previewField) || $previewField === '')) {
            $problems[] = 'the option "previewField" names a file reference field of the record';
        }

        return $problems;
    }

    /**
     * @return array<string, mixed> empty if there is no published reference to online media
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        return $this->images($property, $context, 1)[0] ?? [];
    }

    protected function accepts(FileReference $reference, PropertyMapping $property): bool
    {
        $platform = strtolower($reference->getOriginalFile()->getExtension());
        if (!$this->helpers->hasOnlineMediaHelper($platform)) {
            return false;
        }
        $platforms = $property->option('platforms');

        return !is_array($platforms) || in_array($platform, array_map(
            static fn(mixed $name): string => is_string($name) ? strtolower($name) : '',
            $platforms,
        ), true);
    }

    protected function currentImage(CurrentImage $image, PropertyMapping $property, ConversionContext $context): CurrentImage
    {
        return new CurrentImage(
            $image->reference,
            $image->sizes,
            $image->cropVariant,
            $image->cropVariants,
            true,
            $this->preview($property, $context),
        );
    }

    /**
     * The first published image of the field named by "previewField", if there is one.
     */
    private function preview(PropertyMapping $property, ConversionContext $context): ?FileReference
    {
        $field = $property->option('previewField');
        if (!is_string($field) || $field === '') {
            return null;
        }
        foreach ($this->references->published($context->table, $context->record, $field) as $reference) {
            if ($reference->getOriginalFile()->getType() === FileType::IMAGE->value) {
                return $reference;
            }
        }

        return null;
    }
}
