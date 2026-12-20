<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Shared;

use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Whether a page offers publishing the shared documents of its site: it is the site's
 * root page and the site's mapping file lists shared documents.
 */
final readonly class SharedOffer
{
    public function __construct(
        private SiteFinder $siteFinder,
        private MappingRegistry $mappings,
    ) {}

    /**
     * @return array{Site, MappingConfiguration}|null
     */
    public function forPage(int $pageUid): ?array
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageUid);
            if ($site->getRootPageId() !== $pageUid) {
                return null;
            }
            $mapping = $this->mappings->forSite($site);
        } catch (SiteNotFoundException|InvalidMappingFile) {
            return null;
        }

        return $mapping !== null && $mapping->shared !== [] ? [$site, $mapping] : null;
    }
}
