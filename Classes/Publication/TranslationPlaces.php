<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Publication;

use Doctrine\DBAL\ArrayParameterType;
use Dwenzel\FortletPublisher\Mapping\PageChainReader;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The places of published page translations, and the queueing of those whose place changes:
 * a translation is placed below the translation of the nearest page above that has a publishable
 * one, so a translation that becomes publishable or stops being so moves the published
 * translations below it.
 */
final readonly class TranslationPlaces
{
    private const MAX_DEPTH = 100;

    public function __construct(
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
        private PageChainReader $chainReader,
        private PublicationRepository $publications,
        private QueueRepository $queue,
        private PageMapper $pageMapper,
        private Context $context,
    ) {}

    /**
     * The parent uid of every published translation of the page and the pages below it; null
     * for a translation that has no place.
     *
     * @param int|null $at the time to read start and end times at; now if null
     * @return array<int, ?int> parent by translation uid
     */
    public function snapshot(int $defaultUid, ?int $at = null): array
    {
        $at ??= $this->now();
        try {
            $rootPageId = $this->siteFinder->getSiteByPageId($defaultUid)->getRootPageId();
        } catch (SiteNotFoundException) {
            return [];
        }
        $places = [];
        foreach ($this->publishedTranslations($this->subtree($defaultUid)) as $uid => [$default, $language]) {
            $chain = $this->chainReader->readTranslated($default, $rootPageId, $language);
            $start = $chain?->startPage($at);
            $places[$uid] = $default === $rootPageId ? $rootPageId : ($chain?->parent($at) ?? $start)?->uid;
        }

        return $places;
    }

    /**
     * Queues the published translations whose place differs from the one before, on every target
     * that holds them, unless they cannot be published any more.
     *
     * @param array<int, ?int> $before
     * @return list<int> uids of the queued translations
     */
    public function queueMoved(int $defaultUid, array $before, int $user): array
    {
        $after = $this->snapshot($defaultUid);
        $moved = [];
        foreach ($after as $uid => $parent) {
            if (array_key_exists($uid, $before) && $before[$uid] !== $parent && $parent !== null
                && $this->pageMapper->refusal($uid) === null
            ) {
                $moved[] = $uid;
            }
        }
        if ($moved === []) {
            return [];
        }
        $at = new \DateTimeImmutable('@' . $this->now());
        foreach ($this->publications->findForSources('pages', $moved) as $publication) {
            if (!$publication->isPublished()) {
                continue;
            }
            $uid = $publication->source->uid;
            $this->queue->enqueue($publication->site, $publication->target, $uid, 1, QueueAction::Publish, $user, [$uid => 0], $at, QueueRepository::REASON_MOVED);
        }

        return $moved;
    }

    /**
     * The page and the default-language pages below it.
     *
     * @return list<int>
     */
    private function subtree(int $uid): array
    {
        $all = [$uid];
        $frontier = [$uid];
        for ($depth = 0; $depth < self::MAX_DEPTH && $frontier !== []; $depth++) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
            $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
            $expr = $queryBuilder->expr();
            $rows = $queryBuilder
                ->select('uid')
                ->from('pages')
                ->where(
                    $expr->in('pid', $queryBuilder->createNamedParameter($frontier, ArrayParameterType::INTEGER)),
                    $expr->eq('sys_language_uid', 0),
                    $expr->eq('t3ver_wsid', 0),
                )
                ->executeQuery()
                ->fetchFirstColumn();
            $frontier = array_values(array_diff(array_map(Tca::int(...), $rows), $all));
            array_push($all, ...$frontier);
        }

        return $all;
    }

    /**
     * Translations of the pages that are published to a target.
     *
     * @param list<int> $defaultUids
     * @return array<int, array{int, int}> default uid and language, by translation uid
     */
    private function publishedTranslations(array $defaultUids): array
    {
        $translations = [];
        foreach (array_chunk($defaultUids, 500) as $chunk) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
            $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
            $expr = $queryBuilder->expr();
            $rows = $queryBuilder
                ->select('uid', 'l10n_parent', 'sys_language_uid')
                ->from('pages')
                ->where(
                    $expr->in('l10n_parent', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                    $expr->gt('sys_language_uid', 0),
                    $expr->eq('t3ver_wsid', 0),
                )
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $translations[Tca::int($row['uid'] ?? null)] = [Tca::int($row['l10n_parent'] ?? null), Tca::int($row['sys_language_uid'] ?? null)];
            }
        }
        if ($translations === []) {
            return [];
        }
        $published = [];
        foreach ($this->publications->findForSources('pages', array_keys($translations)) as $publication) {
            if ($publication->isPublished()) {
                $published[$publication->source->uid] = $translations[$publication->source->uid];
            }
        }

        return $published;
    }

    private function now(): int
    {
        $now = $this->context->getPropertyFromAspect('date', 'timestamp');

        return is_int($now) ? $now : time();
    }
}
