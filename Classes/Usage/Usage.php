<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Usage;

/**
 * The pages that use one record.
 */
final readonly class Usage
{
    /**
     * @param list<UsagePage> $pages
     */
    public function __construct(
        public array $pages = [],
    ) {}

    public function count(): int
    {
        return count($this->pages);
    }

    public function publishedOn(string $target): int
    {
        return count($this->publishedPages($target));
    }

    /**
     * @return list<UsagePage>
     */
    public function publishedPages(string $target): array
    {
        return array_values(array_filter($this->pages, static fn(UsagePage $page): bool => $page->isPublishedOn($target)));
    }

    /**
     * The pages, those published on the target first, then by title.
     *
     * @return list<UsagePage>
     */
    public function ordered(string $target): array
    {
        $pages = $this->pages;
        usort($pages, static fn(UsagePage $a, UsagePage $b): int => [$b->isPublishedOn($target), $a->title, $a->uid] <=> [$a->isPublishedOn($target), $b->title, $b->uid]);

        return $pages;
    }
}
