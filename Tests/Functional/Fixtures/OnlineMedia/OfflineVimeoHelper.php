<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Fixtures\OnlineMedia;

use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\VimeoHelper;

/**
 * Vimeo without network access: the preview is only what the test put into typo3temp.
 */
final class OfflineVimeoHelper extends VimeoHelper
{
    public function getPreviewImage(File $file): string
    {
        return $this->getTempFolderPath() . 'vimeo_' . md5($this->getOnlineMediaId($file)) . '.jpg';
    }
}
