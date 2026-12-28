<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Usage;

/**
 * A page that uses a record through one of its content elements: the page itself, or for a
 * translation the page record of that language.
 */
final readonly class UsagePage
{
    /**
     * @param array<string, bool> $publishedOn whether the page is published, by target identifier
     * @param int $defaultUid the page in the default language; its own uid for a page in the default language
     */
    public function __construct(
        public int $uid,
        public string $title,
        public int $language,
        public bool $hidden,
        public array $publishedOn,
        public int $defaultUid = 0,
    ) {}

    /**
     * Published on the target and visible in TYPO3; a hidden page counts as not published.
     */
    public function isPublishedOn(string $target): bool
    {
        return !$this->hidden && ($this->publishedOn[$target] ?? false);
    }
}
