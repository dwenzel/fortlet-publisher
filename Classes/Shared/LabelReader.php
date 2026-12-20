<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Shared;

use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Reads the labels of a translation file for a site language: the translation where
 * there is one, else the source text. Overrides configured in TYPO3 apply.
 */
class LabelReader
{
    public function __construct(
        private readonly LanguageServiceFactory $languageServiceFactory,
    ) {}

    /**
     * @return array<string, string> by id
     */
    public function labels(string $file, SiteLanguage $language): array
    {
        // getLabelsFromResource() is marked internal in TYPO3 13 and 14; it is the one call
        // that returns every label of a file translated with fallback in both versions.
        return $this->languageServiceFactory->createFromSiteLanguage($language)->getLabelsFromResource($file);
    }
}
