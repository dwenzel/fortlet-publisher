<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Shared;

use Dwenzel\FortletPublisher\Configuration\Target;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Computes a shared document of a site, such as interface labels. Sources are found by
 * their name, which the mapping file uses as `as`. An installation adds a source by
 * implementing this interface in a service with autoconfiguration; names must be unique.
 */
#[AutoconfigureTag(self::TAG)]
interface SharedSource
{
    public const TAG = 'fortlet.shared-source';

    public function name(): string;

    /**
     * Problems with the options of a document, each as a sentence.
     *
     * @param array<array-key, mixed> $options
     * @return list<string>
     */
    public function validate(array $options): array;

    /**
     * The document for a language of the site and the target it is sent to (file addresses
     * depend on the target; none when a mapping is checked), with warnings that do not stop it.
     *
     * @param array<array-key, mixed> $options
     * @throws SharedDocumentProblem when the document cannot be computed
     */
    public function document(Site $site, SiteLanguage $language, array $options, ?Target $target = null): SharedDocument;
}
