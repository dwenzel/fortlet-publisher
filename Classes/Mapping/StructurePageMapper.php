<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Maps only the structure of a page: id, parent, name, slug, root flag,
 * title and description, and the locale of the site's root page.
 *
 * No type, data or slots are sent; the target applies its default page type.
 */
final readonly class StructurePageMapper implements PageMapper
{
    /**
     * Link, shortcut, backend section, mount point, spacer, folder and recycler:
     * page types that are not shown as pages. All others are published.
     */
    private const NOT_PUBLISHED_TYPES = [3, 4, 6, 7, 199, 254, 255];
    private const SLUG_SEGMENT = '/^[a-z0-9_-]+$/';

    public function __construct(
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
        private TargetRegistry $targetRegistry,
        private FortletIdGenerator $idGenerator,
    ) {}

    public function isPublishable(int $pageUid): bool
    {
        try {
            $this->map($pageUid);
        } catch (NotPublishable) {
            return false;
        }

        return true;
    }

    public function map(int $pageUid): PageDocument
    {
        $page = $this->page($pageUid);
        if ((int)$page['sys_language_uid'] !== 0 || (int)$page['t3ver_wsid'] !== 0 || (int)$page['t3ver_oid'] !== 0) {
            throw NotPublishable::notLive();
        }
        if (in_array((int)$page['doktype'], self::NOT_PUBLISHED_TYPES, true)) {
            throw NotPublishable::pageType();
        }
        if ((int)$page['hidden'] !== 0) {
            throw NotPublishable::hidden();
        }
        $site = $this->site($pageUid);
        $namespace = $this->targetRegistry->forSite($site)->idNamespace;
        if ($namespace === null) {
            throw NotPublishable::noNamespace($site->getIdentifier());
        }

        $id = $this->idGenerator->forUid($namespace, 'pages', $pageUid);
        $document = ['id' => $id, 'name' => (string)$page['title']];
        if ($pageUid === $site->getRootPageId()) {
            $document['slug'] = '';
            $document['isRoot'] = true;
            $document['locale'] = $this->locale($site);
        } else {
            $document['slug'] = $this->slugSegment((string)$page['slug']);
            $document['parent'] = $this->idGenerator->forUid($namespace, 'pages', (int)$page['pid']);
        }
        $metadata = ['title' => (string)$page['title']];
        if ((string)$page['description'] !== '') {
            $metadata['description'] = (string)$page['description'];
        }
        $document['metadata'] = $metadata;

        return new PageDocument(new RecordReference('pages', $pageUid), $site->getIdentifier(), $id, $document);
    }

    /**
     * @return array{pid: int|string, sys_language_uid: int|string, t3ver_wsid: int|string, t3ver_oid: int|string, doktype: int|string, hidden: int|string, title: string, slug: string, description: string}
     */
    private function page(int $uid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $row = $queryBuilder
            ->select('pid', 'sys_language_uid', 't3ver_wsid', 't3ver_oid', 'doktype', 'hidden', 'title', 'slug', 'description')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, \Doctrine\DBAL\ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAssociative();
        if (!is_array($row)) {
            throw NotPublishable::pageNotFound($uid);
        }

        return [
            'pid' => self::intOrString($row['pid'] ?? 0),
            'sys_language_uid' => self::intOrString($row['sys_language_uid'] ?? 0),
            't3ver_wsid' => self::intOrString($row['t3ver_wsid'] ?? 0),
            't3ver_oid' => self::intOrString($row['t3ver_oid'] ?? 0),
            'doktype' => self::intOrString($row['doktype'] ?? 0),
            'hidden' => self::intOrString($row['hidden'] ?? 0),
            'title' => self::string($row['title'] ?? ''),
            'slug' => self::string($row['slug'] ?? ''),
            'description' => self::string($row['description'] ?? ''),
        ];
    }

    private function site(int $pageUid): Site
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageUid);
        } catch (SiteNotFoundException) {
            throw NotPublishable::noSite();
        }
    }

    private function slugSegment(string $slug): string
    {
        $segments = explode('/', trim($slug, '/'));
        $segment = (string)end($segments);
        if (preg_match(self::SLUG_SEGMENT, $segment) !== 1) {
            throw NotPublishable::slug($slug);
        }

        return $segment;
    }

    private function locale(Site $site): string
    {
        $locale = $site->getDefaultLanguage()->getLocale();
        $country = $locale->getCountryCode();

        return $locale->getLanguageCode() . ($country !== null && $country !== '' ? '-' . strtoupper($country) : '');
    }

    private static function intOrString(mixed $value): int|string
    {
        return is_int($value) || is_string($value) ? $value : 0;
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string)$value : '';
    }
}
