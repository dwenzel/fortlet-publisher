<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

/**
 * A page and the pages above it up to the site's root page, read from the live records.
 *
 * Folders and spacers do not appear in URLs, as in TYPO3's slugs: they are skipped for the
 * parent and the path, and do not block publishing, whether hidden or not.
 */
final readonly class PageChain
{
    /** Spacer and folder */
    public const SKIPPED_TYPES = [199, 254];

    /** Link, backend section, mount point, spacer, folder and recycler; shortcuts are sent as redirect pages */
    public const NOT_PUBLISHED_TYPES = [3, 6, 7, 199, 254, 255];

    /** Shortcut */
    public const SHORTCUT = 4;

    /**
     * @param non-empty-list<ChainPage> $pages the page first, the root page last
     */
    public function __construct(
        public array $pages,
    ) {}

    /**
     * The nearest page above that is not a folder or spacer; null for the root page.
     */
    public function parent(): ?ChainPage
    {
        foreach (array_slice($this->pages, 1) as $page) {
            if (!$page->isSkipped()) {
                return $page;
            }
        }

        return null;
    }

    /**
     * Whether folders or spacers lie between the page and its parent on the target,
     * so that TYPO3's menus of the page above do not reach it.
     */
    public function isLifted(): bool
    {
        return isset($this->pages[1]) && $this->pages[1]->isSkipped();
    }

    /**
     * The nearest page above that keeps the page from being published: hidden, outside its start
     * and end time at the given time, or of a type that is not published (other than folders and
     * spacers).
     */
    public function blocking(int $now): ?ChainPage
    {
        foreach (array_slice($this->pages, 1) as $page) {
            if ($page->isSkipped()) {
                continue;
            }
            if ($page->hidden || $page->isOutsideWindow($now) || in_array($page->doktype, self::NOT_PUBLISHED_TYPES, true)) {
                return $page;
            }
        }

        return null;
    }

    /**
     * The page's path on the Fortlet site: the last slug segments of the page and of the pages
     * above it, without the root page, folders and spacers.
     */
    public function path(): string
    {
        $segments = [];
        foreach (array_slice($this->pages, 0, -1) as $index => $page) {
            if ($index > 0 && $page->isSkipped()) {
                continue;
            }
            array_unshift($segments, $page->slugSegment());
        }

        return '/' . implode('/', $segments);
    }
}
