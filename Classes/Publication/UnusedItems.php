<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Publication;

use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Finds the items of `records` entries with `publish: withPages` that no page published on a
 * target refers to, as recorded when the pages were published.
 *
 * Nothing is unused while the references of some published page on the target are not
 * recorded, or when the site's mapping file is missing or invalid.
 */
final readonly class UnusedItems
{
    public function __construct(
        private PublicationRepository $publications,
        private MappingRegistry $mappings,
        private SiteFinder $siteFinder,
    ) {}

    /**
     * The tables of the site whose items follow their pages.
     *
     * @return list<string>
     */
    public function followingTables(Site $site): array
    {
        try {
            $mapping = $this->mappings->forSite($site);
        } catch (InvalidMappingFile) {
            return [];
        }
        $tables = [];
        foreach ($mapping === null ? [] : $mapping->records as $table => $records) {
            if ($records->followsPages()) {
                $tables[] = $table;
            }
        }

        return $tables;
    }

    /**
     * Whether unused items can be found on the target: the references of all its published
     * pages are recorded.
     */
    public function canSelect(string $siteIdentifier, string $targetIdentifier): bool
    {
        return $this->publications->itemsRecorded($siteIdentifier, $targetIdentifier);
    }

    /**
     * The unused items on the target; with $among, only those of these records. Empty while
     * the references of the target are not all recorded.
     *
     * @param ?list<RecordReference> $among
     * @return list<Publication>
     */
    public function select(string $siteIdentifier, string $targetIdentifier, ?array $among = null): array
    {
        try {
            $site = $this->siteFinder->getSiteByIdentifier($siteIdentifier);
        } catch (SiteNotFoundException) {
            return [];
        }
        $tables = $this->followingTables($site);
        if ($tables === [] || $among === [] || !$this->canSelect($siteIdentifier, $targetIdentifier)) {
            return [];
        }

        return $this->publications->findUnusedItems($siteIdentifier, $targetIdentifier, $tables, $among);
    }
}
