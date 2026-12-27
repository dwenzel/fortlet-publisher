<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Queue;

use Doctrine\DBAL\ParameterType;
use Dwenzel\FortletPublisher\Mapping\ChainPage;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageChainReader;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The pages above a page that are not on a target according to the publisher's records, so
 * that the target would reject the page: from the page it is placed below on the target
 * upwards, up to the first page that is on the target. Folders and spacers are skipped, as
 * the target does not hold them; for a translation, the translations it is placed below.
 */
final readonly class PagesAbove
{
    private const MAX_PAGES = 50;

    public function __construct(
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
        private PageChainReader $chains,
        private PublicationRepository $publications,
        private PageMapper $pageMapper,
        private Context $context,
    ) {}

    /**
     * @return list<array{uid: int, title: string, refusal: ?NotPublishable}> nearest first
     */
    public function notOnTarget(int $pageUid, string $targetIdentifier): array
    {
        try {
            // through the default page: the translation of the root page lies outside the root line
            $rootPageId = $this->siteFinder->getSiteByPageId($this->language($pageUid)[0])->getRootPageId();
        } catch (SiteNotFoundException) {
            return [];
        }
        $missing = [];
        $current = $pageUid;
        for ($count = 0; $count < self::MAX_PAGES; $count++) {
            $parent = $this->parent($current, $rootPageId);
            if ($parent === null || $this->isOnTarget($parent->uid, $targetIdentifier)) {
                break;
            }
            $missing[] = ['uid' => $parent->uid, 'title' => $parent->title, 'refusal' => $this->pageMapper->refusal($parent->uid)];
            $current = $parent->uid;
        }

        return $missing;
    }

    /**
     * The page a page is placed below on the target; null for the root page and the start page
     * of a language.
     */
    private function parent(int $pageUid, int $rootPageId): ?ChainPage
    {
        [$defaultUid, $language] = $this->language($pageUid);
        if ($language === 0) {
            return $this->chains->read($defaultUid, $rootPageId)?->parent();
        }
        $chain = $this->chains->readTranslated($defaultUid, $rootPageId, $language);
        if ($chain === null || $defaultUid === $rootPageId) {
            return null;
        }
        $now = $this->now();

        return $chain->parent($now) ?? $chain->startPage($now);
    }

    /**
     * The default page and the language of a page.
     *
     * @return array{int, int}
     */
    private function language(int $pageUid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $row = $queryBuilder
            ->select('l10n_parent', 'sys_language_uid')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageUid, ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAssociative();
        $language = Tca::int(is_array($row) ? $row['sys_language_uid'] ?? null : null);
        $parent = Tca::int(is_array($row) ? $row['l10n_parent'] ?? null : null);

        return $language > 0 && $parent > 0 ? [$parent, $language] : [$pageUid, 0];
    }

    private function isOnTarget(int $pageUid, string $targetIdentifier): bool
    {
        return $this->publications->find(new RecordReference('pages', $pageUid), $targetIdentifier)?->isPublished() === true;
    }

    private function now(): int
    {
        $now = $this->context->getPropertyFromAspect('date', 'timestamp');

        return is_int($now) ? $now : time();
    }
}
