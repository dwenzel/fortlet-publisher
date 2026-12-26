<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Fixtures\OnlineMedia;

use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\YouTubeHelper;

/**
 * YouTube without network access: the preview is only what the test put into typo3temp.
 */
final class OfflineYouTubeHelper extends YouTubeHelper
{
    public function getPreviewImage(File $file): string
    {
        return $this->getTempFolderPath() . 'youtube_' . md5($this->getOnlineMediaId($file)) . '.jpg';
    }
}
