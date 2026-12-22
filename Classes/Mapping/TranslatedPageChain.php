<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

/**
 * The chain of a default-language page with the translations of its pages in one language,
 * for the place of a translation on the target: below the translation of the nearest page above
 * (folders and spacers skipped) that has a publishable translation, else below the start page of
 * the language, the translation of the root page.
 */
final readonly class TranslatedPageChain
{
    /**
     * @param array<int, ChainPage> $translations live translations by the uid of their default page
     */
    public function __construct(
        public PageChain $chain,
        public int $language,
        public array $translations,
    ) {}

    public function translationOf(int $defaultUid): ?ChainPage
    {
        return $this->translations[$defaultUid] ?? null;
    }

    /**
     * The translation of the root page, if it is publishable at the given time.
     */
    public function startPage(int $now): ?ChainPage
    {
        $root = $this->chain->pages[array_key_last($this->chain->pages)];
        $translation = $this->translationOf($root->uid);

        return $translation !== null && self::isPublishable($translation, $now) ? $translation : null;
    }

    /**
     * The translation the page's translation is placed below; null for the start page of the language.
     */
    public function parent(int $now): ?ChainPage
    {
        foreach ($this->ancestors() as $page) {
            $translation = $this->translationOf($page->uid);
            if ($translation !== null && self::isPublishable($translation, $now)) {
                return $translation;
            }
        }

        return null;
    }

    /**
     * The path of the page's translation on the target: the language's segment, then the last
     * slug segments of the publishable translations above it and of the translation itself.
     */
    public function path(string $languageSegment, int $now): ?string
    {
        $own = $this->translationOf($this->chain->pages[0]->uid);
        if ($own === null) {
            return null;
        }
        if (count($this->chain->pages) === 1) {
            return '/' . $languageSegment;
        }
        $segments = [$own->slugSegment()];
        foreach ($this->ancestors() as $page) {
            $translation = $this->translationOf($page->uid);
            if ($translation !== null && self::isPublishable($translation, $now)) {
                $segments[] = $translation->slugSegment();
            }
        }

        return '/' . $languageSegment . '/' . implode('/', array_reverse($segments));
    }

    /**
     * Whether the translation is placed higher than its page in TYPO3: below folders or spacers,
     * or because the page above it has no publishable translation. TYPO3's menus of the language
     * do not reach such a page.
     */
    public function isLifted(int $now): bool
    {
        if ($this->chain->isLifted()) {
            return true;
        }
        $above = $this->chain->pages[1] ?? null;
        if ($above === null || $above === $this->chain->pages[array_key_last($this->chain->pages)]) {
            return false;
        }
        $translation = $this->translationOf($above->uid);

        return $translation === null || !self::isPublishable($translation, $now);
    }

    /**
     * Pages above the page, without folders, spacers and the root page, the nearest first.
     *
     * @return list<ChainPage>
     */
    private function ancestors(): array
    {
        $pages = array_slice($this->chain->pages, 1, -1);

        return array_values(array_filter($pages, static fn(ChainPage $page): bool => !$page->isSkipped()));
    }

    /**
     * A translation counts if it is visible and inside its time window; its default page is
     * checked with the default chain.
     */
    private static function isPublishable(ChainPage $translation, int $now): bool
    {
        return !$translation->hidden && !$translation->isOutsideWindow($now);
    }
}
