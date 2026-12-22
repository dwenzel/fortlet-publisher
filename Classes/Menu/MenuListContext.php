<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Menu;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The page a menu list is computed for.
 */
final readonly class MenuListContext
{
    /**
     * @param array<string, mixed> $page the page record
     * @param \Closure(PropertyMapping): mixed $value
     * @param list<int> $languages the languages entries are looked up in, in order; 0 is the default
     */
    public function __construct(
        public array $page,
        public int $pageUid,
        public Site $site,
        public string $idNamespace,
        private \Closure $value,
        public array $languages = [0],
    ) {}

    /**
     * The value a property computes for the page; null if it has none.
     */
    public function value(PropertyMapping $property): mixed
    {
        return ($this->value)($property);
    }
}
