<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Turns a link of the CMS into an address that works on the Fortlet site.
 *
 * - page of the same site: its path on the Fortlet site, for example /about/team; for a record
 *   in another language the path of the page's version in that language, following the
 *   fallbacks of the site language (none in a strict language without translation)
 * - page of another site: its URL on that site
 * - file: its absolute address on the target's file host (see FileAddresses)
 * - external, mail and phone links: unchanged
 * - anything else, and links to pages or files that do not exist: null
 *
 * Fragments that name content elements (#c123, or #123 as the link browser
 * writes them) are dropped; other fragments are kept.
 */
final readonly class LinkResolver
{
    private const CONTENT_FRAGMENT = '/^c?\d+$/';

    public function __construct(
        private LinkService $linkService,
        private SiteFinder $siteFinder,
        private PageChainReader $chainReader,
        private FileAddresses $files,
        private LanguageChain $languageChain,
        private Context $context,
    ) {}

    /**
     * @param int $language the language of the record the link is in; 0 for the default
     */
    public function resolve(string $link, Site $site, ?Target $target = null, int $language = 0): ?string
    {
        $link = trim($link);
        if ($link === '') {
            return null;
        }
        try {
            $resolved = $this->linkService->resolve($link);
        } catch (\Throwable) {
            return null;
        }

        return match ($resolved['type'] ?? null) {
            LinkService::TYPE_URL, LinkService::TYPE_TELEPHONE => $link,
            // plain, never encrypted: the Fortlet server protects addresses while rendering
            LinkService::TYPE_EMAIL => str_starts_with(strtolower($link), 'mailto:') ? $link : 'mailto:' . $link,
            LinkService::TYPE_PAGE => $this->page($resolved, $site, $language),
            LinkService::TYPE_FILE => $this->file($resolved['file'] ?? null, $site, $target),
            default => null,
        };
    }

    /**
     * @param array<array-key, mixed> $resolved
     */
    private function page(array $resolved, Site $site, int $language): ?string
    {
        $uid = $resolved['pageuid'] ?? null;
        if (!is_numeric($uid) || (int)$uid <= 0) {
            return null;
        }
        $fragment = $resolved['fragment'] ?? '';
        $fragment = is_string($fragment) && $fragment !== '' && preg_match(self::CONTENT_FRAGMENT, $fragment) !== 1
            ? '#' . $fragment
            : '';
        try {
            $pageSite = $this->siteFinder->getSiteByPageId((int)$uid);
        } catch (SiteNotFoundException) {
            return null;
        }
        if ($pageSite->getIdentifier() !== $site->getIdentifier()) {
            try {
                return (string)$pageSite->getRouter()->generateUri((int)$uid) . $fragment;
            } catch (\Throwable) {
                return null;
            }
        }
        $path = $this->pathIn((int)$uid, $site, $language);

        return $path === null ? null : $path . $fragment;
    }

    /**
     * The path of the page's version in the first language of the language's chain that has one.
     */
    private function pathIn(int $uid, Site $site, int $language): ?string
    {
        foreach ($this->languageChain->of($site, $language) as $candidate) {
            if ($candidate <= 0) {
                return $this->chainReader->read($uid, $site->getRootPageId())?->path();
            }
            try {
                $segment = LanguagePath::segment($site, $site->getLanguageById($candidate));
            } catch (\InvalidArgumentException) {
                continue;
            }
            $chain = $segment === null ? null : $this->chainReader->readTranslated($uid, $site->getRootPageId(), $candidate);
            $own = $chain?->translationOf($uid);
            if ($chain === null || $own === null || $own->hidden || $own->isOutsideWindow($this->now())) {
                continue;
            }

            return $chain->path((string)$segment, $this->now());
        }

        return null;
    }

    private function now(): int
    {
        $now = $this->context->getPropertyFromAspect('date', 'timestamp');

        return is_int($now) ? $now : time();
    }

    private function file(mixed $file, Site $site, ?Target $target): ?string
    {
        return $file instanceof FileInterface ? $this->files->url($file, $site, $target) : null;
    }
}
