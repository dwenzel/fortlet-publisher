<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Menu;

use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\DataMapper;
use Dwenzel\FortletPublisher\Mapping\LanguageChain;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Computes the menu lists a page carries, by the sources the mapping file names, and checks
 * every entry against the format the target accepts.
 */
final readonly class MenuLists
{
    public function __construct(
        private MenuListSourceRegistry $sources,
        private DataMapper $dataMapper,
        private LanguageChain $languageChain,
    ) {}

    /**
     * @param array<string, mixed> $page the page record
     * @return array<string, list<array<string, mixed>>> lists by name; names without a list are left out
     * @throws NotPublishable when a source computes an invalid entry
     */
    public function forPage(MappingConfiguration $mapping, array $page, int $pageUid, Site $site, string $namespace): array
    {
        if ($mapping->menus === []) {
            return [];
        }
        $context = new MenuListContext(
            $page,
            $pageUid,
            $site,
            $namespace,
            fn(PropertyMapping $property): mixed => $this->dataMapper->map('pages', $page, ['value' => $property], $site)['value'] ?? null,
            $this->languageChain->of($site, LanguageChain::languageOf('pages', $page)),
        );
        $lists = [];
        foreach ($mapping->menus as $name => $menu) {
            $list = $this->sources->get($menu->source)->list($context, $menu->options);
            if ($list === null) {
                continue;
            }
            foreach ($list as $index => $entry) {
                $problem = self::problem($entry);
                if ($problem !== null) {
                    throw NotPublishable::menuEntry($name, $index, $problem);
                }
            }
            $lists[$name] = $list;
        }

        return $lists;
    }

    /**
     * What is wrong with an entry, or null.
     *
     * @param array<array-key, mixed> $entry
     */
    public static function problem(array $entry): ?string
    {
        foreach (array_keys($entry) as $key) {
            if (!in_array($key, ['page', 'url', 'title', 'values'], true)) {
                return sprintf('it has the unknown key "%s"', $key);
            }
        }
        $page = $entry['page'] ?? null;
        $url = $entry['url'] ?? null;
        $title = $entry['title'] ?? null;
        if (($page === null) === ($url === null)) {
            return 'it needs either a page or an address';
        }
        if ($page !== null && (!is_string($page) || $page === '')) {
            return 'its page is not an id';
        }
        if ($url !== null && (!is_string($url) || $url === '')) {
            return 'its address is not text';
        }
        if ($url !== null && $title === null) {
            return 'a link needs a title';
        }
        if ($title !== null && (!is_string($title) || trim($title) === '')) {
            return 'its title is not text';
        }
        $values = $entry['values'] ?? [];
        if (!is_array($values) || ($values !== [] && array_is_list($values))) {
            return 'its values are not a map';
        }
        foreach (array_keys($values) as $name) {
            if (in_array((string)$name, PagesSource::RESERVED, true)) {
                return sprintf('the value "%s" has a name the target uses itself', $name);
            }
        }

        return null;
    }
}
