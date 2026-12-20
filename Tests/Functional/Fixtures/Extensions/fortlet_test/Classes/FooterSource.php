<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Fixtures\Extensions\fortlet_test\Classes;

use Dwenzel\FortletPublisher\Shared\SharedDocument;
use Dwenzel\FortletPublisher\Shared\SharedSource;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * A source of the installation: the site's footer note in the given language.
 */
final class FooterSource implements SharedSource
{
    public function name(): string
    {
        return 'footer';
    }

    public function validate(array $options): array
    {
        return [];
    }

    public function document(Site $site, SiteLanguage $language, array $options): SharedDocument
    {
        return new SharedDocument(['note' => $site->getIdentifier() . ' ' . $language->getLocale()->getLanguageCode()]);
    }
}
