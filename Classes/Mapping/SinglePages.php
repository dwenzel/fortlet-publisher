<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\SinglePageMapping;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Finds the pages that the entries of `pages.single` name in a site. Settings belong to
 * the site, so they are read when a page is mapped, not when the mapping file is parsed.
 */
final readonly class SinglePages
{
    /**
     * The id of the page an entry names in the site; null when its setting is not set or
     * holds no page id.
     */
    public function pageUid(SinglePageMapping $entry, Site $site): ?int
    {
        if ($entry->page !== null) {
            return $entry->page;
        }
        $value = $site->getSettings()->get((string)$entry->setting);
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        return is_string($value) && preg_match('/^[1-9][0-9]*$/', $value) === 1 ? (int)$value : null;
    }

    /**
     * The first entry that names the page, given by the uid of its default language.
     */
    public function forPage(MappingConfiguration $mapping, int $defaultUid, Site $site): ?SinglePageMapping
    {
        foreach ($mapping->singlePages as $entry) {
            if ($this->pageUid($entry, $site) === $defaultUid) {
                return $entry;
            }
        }

        return null;
    }
}
