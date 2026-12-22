<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * The path segment of a site language other than the default on the Fortlet site: its base
 * must be one segment on the domain of the default language, as `/en/`.
 */
final class LanguagePath
{
    private const SEGMENT = '/^[a-z0-9_-]+$/';

    /**
     * Null if the language has no path of its own: another domain, or no single segment.
     */
    public static function segment(Site $site, SiteLanguage $language): ?string
    {
        $base = $language->getBase();
        $defaultHost = $site->getDefaultLanguage()->getBase()->getHost();
        $segment = trim($base->getPath(), '/');
        if (($base->getHost() !== '' && $base->getHost() !== $defaultHost) || preg_match(self::SEGMENT, $segment) !== 1) {
            return null;
        }

        return $segment;
    }
}
