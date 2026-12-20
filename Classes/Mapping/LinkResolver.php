<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Turns a link of the CMS into an address that works on the Fortlet site.
 *
 * - page of the same site: its path on the Fortlet site, for example /about/team
 * - page of another site: its URL on that site
 * - file: its public URL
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
    ) {}

    public function resolve(string $link, Site $site): ?string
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
            LinkService::TYPE_URL, LinkService::TYPE_EMAIL, LinkService::TYPE_TELEPHONE => $link,
            LinkService::TYPE_PAGE => $this->page($resolved, $site),
            LinkService::TYPE_FILE => $this->file($resolved['file'] ?? null, $site),
            default => null,
        };
    }

    /**
     * @param array<array-key, mixed> $resolved
     */
    private function page(array $resolved, Site $site): ?string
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
        $path = $this->chainReader->read((int)$uid, $site->getRootPageId())?->path();

        return $path === null ? null : $path . $fragment;
    }

    private function file(mixed $file, Site $site): ?string
    {
        if (!$file instanceof FileInterface) {
            return null;
        }
        $url = $file->getPublicUrl();
        if ($url === null) {
            return null;
        }
        if (str_contains($url, '://') || str_starts_with($url, '//')) {
            return $url;
        }
        // a path, with or without leading slash, from the root of the site
        $url = '/' . ltrim($url, '/');
        $base = $site->getBase();

        return $base->getHost() === ''
            ? $url
            : rtrim((string)$base->withPath('')->withQuery('')->withFragment(''), '/') . $url;
    }
}
