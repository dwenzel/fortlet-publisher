<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Configuration;

use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Provides the Fortlet targets of the configured sites.
 */
final readonly class TargetRegistry
{
    public function __construct(
        private SiteFinder $siteFinder,
        private TargetConfigurationParser $parser,
    ) {}

    public function forSite(Site $site): SiteTargets
    {
        return $this->parser->parse($site->getIdentifier(), $site->getConfiguration());
    }

    /**
     * @throws SiteNotFoundException
     */
    public function forSiteIdentifier(string $siteIdentifier): SiteTargets
    {
        return $this->forSite($this->siteFinder->getSiteByIdentifier($siteIdentifier));
    }

    /**
     * The targets of every site, in the order the site finder returns the sites.
     *
     * @return list<SiteTargets>
     */
    public function all(): array
    {
        $result = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            $result[] = $this->forSite($site);
        }

        return $result;
    }
}
