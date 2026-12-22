<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Fixtures\Extensions\fortlet_test\Classes;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Mapping\FileAddresses;
use Dwenzel\FortletPublisher\Shared\SharedDocument;
use Dwenzel\FortletPublisher\Shared\SharedSource;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A source of the installation: the site's footer note in the given language.
 */
final class FooterSource implements SharedSource
{
    /** Identifier of the target of the last document, to show that the target reaches sources. */
    public static ?string $lastTarget = null;

    /** Combined identifier of a file whose address the document carries as "logo", if set. */
    public static ?string $logo = null;

    public function name(): string
    {
        return 'footer';
    }

    public function validate(array $options): array
    {
        return [];
    }

    public function document(Site $site, SiteLanguage $language, array $options, ?Target $target = null): SharedDocument
    {
        self::$lastTarget = $target?->identifier;

        $data = ['note' => $site->getIdentifier() . ' ' . $language->getLocale()->getLanguageCode()];
        if (self::$logo !== null) {
            $file = GeneralUtility::makeInstance(ResourceFactory::class)->getFileObjectFromCombinedIdentifier(self::$logo);
            if ($file !== null) {
                $data['logo'] = GeneralUtility::makeInstance(FileAddresses::class)->url($file, $site, $target);
            }
        }

        return new SharedDocument($data);
    }
}
