<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperInterface;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperRegistry;

/**
 * Base of the converters that describe the video in the data of onlineMedia.
 */
abstract class AbstractOnlineMediaPropertyConverter extends OptionsConverter implements ReadsNoField
{
    public function __construct(
        private readonly OnlineMediaHelperRegistry $helpers,
    ) {}

    /**
     * Problems of the property in the data of onlineMedia, or outside it.
     *
     * @return list<string>
     */
    public function validateInOnlineMedia(PropertyMapping $property, bool $inOnlineMedia): array
    {
        return $inOnlineMedia ? [] : [sprintf('the converter "%s" is only used in the data of onlineMedia', $this->name())];
    }

    /**
     * The video whose data is mapped, or null outside the data of onlineMedia.
     */
    protected function file(ConversionContext $context): ?File
    {
        if ($context->image === null || !$context->image->onlineMedia) {
            return null;
        }

        return $context->image->reference->getOriginalFile();
    }

    protected function helper(File $file): ?OnlineMediaHelperInterface
    {
        $helper = $this->helpers->getOnlineMediaHelper($file);

        return $helper === false ? null : $helper;
    }

    /**
     * The id of the video on its platform, as TYPO3 stores it.
     */
    protected function mediaId(File $file): ?string
    {
        $id = $this->helper($file)?->getOnlineMediaId($file);

        return is_string($id) && $id !== '' ? $id : null;
    }
}
