<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * The locale of a site language as Fortlet expects it: language and country, e.g. `de-DE`.
 */
final class LocaleFormat
{
    public static function of(SiteLanguage $language): string
    {
        $locale = $language->getLocale();
        $country = $locale->getCountryCode();

        return $locale->getLanguageCode() . ($country !== null && $country !== '' ? '-' . strtoupper($country) : '');
    }
}
