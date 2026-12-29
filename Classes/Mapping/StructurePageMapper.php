<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Maps only the structure of a page: id, parent (the nearest page above that is not a
 * folder or spacer), name, slug, root flag,
 * title and description, and the locale of the site's root page. A translation is placed in the
 * branch of its language: see TranslatedPageChain.
 *
 * No type, data or slots are sent; the target applies its default page type. A shortcut is sent
 * as a redirect page: `redirect` names the page it leads to by its Fortlet id, or the first child
 * the target holds, as its shortcut mode says.
 */
final readonly class StructurePageMapper implements PageMapper
{
    private const SLUG_SEGMENT = '/^[a-z0-9_-]+$/';

    /** Shortcut modes of TYPO3: selected page (or first subpage without one), first subpage, random subpage, parent page */
    private const MODE_SELECTED = 0;
    private const MODE_PARENT = 3;

    public function __construct(
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
        private TargetRegistry $targetRegistry,
        private FortletIdGenerator $idGenerator,
        private PageChainReader $chainReader,
        private Context $context,
    ) {}

    public function isPublishable(int $pageUid): bool
    {
        return $this->refusal($pageUid) === null;
    }

    public function refusal(int $pageUid): ?NotPublishable
    {
        try {
            $this->map($pageUid);
        } catch (NotPublishable $e) {
            // the start time is checked last: everything else allows publishing
            return $e->reason === 'startsLater' ? null : $e;
        }

        return null;
    }

    public function map(int $pageUid, ?Target $target = null): PageDocument
    {
        $page = $this->page($pageUid);
        if ((int)$page['t3ver_wsid'] !== 0 || (int)$page['t3ver_oid'] !== 0 || (int)$page['sys_language_uid'] < 0) {
            throw NotPublishable::notLive();
        }
        if ((int)$page['sys_language_uid'] > 0) {
            return $this->translation($pageUid, $page, $target);
        }
        if (in_array((int)$page['doktype'], PageChain::NOT_PUBLISHED_TYPES, true)) {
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
            $document['parent'] = $this->idGenerator->forUid($namespace, 'pages', $this->parent($pageUid, $site));
        }
        $metadata = ['title' => (string)$page['title']];
        if ((string)$page['description'] !== '') {
            $metadata['description'] = (string)$page['description'];
        }
        $document['metadata'] = $metadata;
        $redirect = $this->redirect($page, $site, $namespace, $document['parent'] ?? null, 0);
        if ($redirect !== null) {
            $document['redirect'] = $redirect;
        }
        $maxAge = PageLifetime::fromTimeout((int)$page['cache_timeout']);
        if ($maxAge !== null && PageLifetime::sentTo($target)) {
            $document['cache'] = PageLifetime::property($maxAge);
        }

        // last, so that a page refused for its start time is publishable in every other respect
        $starttime = (int)$page['starttime'];
        $endtime = (int)$page['endtime'];
        if ($starttime > $this->now()) {
            throw NotPublishable::startsLater($starttime);
        }
        if ($endtime > 0 && $endtime <= $this->now()) {
            throw NotPublishable::ended($endtime);
        }

        return new PageDocument(new RecordReference('pages', $pageUid), $site->getIdentifier(), $id, $document);
    }

    /**
     * A page translation, placed below the translation of the nearest page above that has a
     * publishable one, else below the start page of its language (the root page's translation).
     *
     * @param array{pid: int|string, sys_language_uid: int|string, l10n_parent: int|string, t3ver_wsid: int|string, t3ver_oid: int|string, doktype: int|string, hidden: int|string, title: string, slug: string, description: string, starttime: int|string, endtime: int|string, shortcut: int|string, shortcut_mode: int|string, cache_timeout: int|string} $page
     */
    private function translation(int $pageUid, array $page, ?Target $target): PageDocument
    {
        $language = (int)$page['sys_language_uid'];
        $defaultUid = (int)$page['l10n_parent'];
        if ($defaultUid <= 0) {
            throw NotPublishable::notLive();
        }
        $site = $this->site($defaultUid);
        try {
            $siteLanguage = $site->getLanguageById($language);
        } catch (\InvalidArgumentException) {
            throw NotPublishable::languageNotPublished((string)$language, $target->label ?? '');
        }
        if ($target !== null && !$target->publishesLanguage($language)) {
            throw NotPublishable::languageNotPublished($siteLanguage->getTitle(), $target->label);
        }
        $segment = $this->languageSegment($site, $siteLanguage);
        // the default page decides as in TYPO3: its type, visibility, time and the pages above it
        $this->map($defaultUid);
        if (in_array((int)$page['doktype'], PageChain::NOT_PUBLISHED_TYPES, true)) {
            throw NotPublishable::pageType();
        }
        if ((int)$page['hidden'] !== 0) {
            throw NotPublishable::hidden();
        }
        $chain = $this->chainReader->readTranslated($defaultUid, $site->getRootPageId(), $language);
        if ($chain === null) {
            throw NotPublishable::noSite();
        }
        $namespace = (string)$this->targetRegistry->forSite($site)->idNamespace;
        $id = $this->idGenerator->forUid($namespace, 'pages', $pageUid);
        // all translations of a page name the default page, also one made from another translation
        $document = ['id' => $id, 'name' => (string)$page['title'], 'translationOf' => $this->idGenerator->forUid($namespace, 'pages', $defaultUid)];
        if ($defaultUid === $site->getRootPageId()) {
            $document['slug'] = $segment;
            $document['parent'] = $this->idGenerator->forUid($namespace, 'pages', $site->getRootPageId());
            $document['locale'] = LocaleFormat::of($siteLanguage);
        } else {
            $start = $chain->startPage($this->now()) ?? throw NotPublishable::languageStartPageMissing($siteLanguage->getTitle());
            $document['slug'] = $this->slugSegment((string)$page['slug']);
            $document['parent'] = $this->idGenerator->forUid($namespace, 'pages', ($chain->parent($this->now()) ?? $start)->uid);
        }
        $metadata = ['title' => (string)$page['title']];
        if ((string)$page['description'] !== '') {
            $metadata['description'] = (string)$page['description'];
        }
        $document['metadata'] = $metadata;
        // the default page decides the shortcut mode and the selected page
        $redirect = $this->redirect($this->page($defaultUid), $site, $namespace, $document['parent'], $language, $siteLanguage->getTitle());
        if ($redirect !== null) {
            $document['redirect'] = $redirect;
        }
        // its own cache lifetime, else that of the default page
        $maxAge = PageLifetime::fromTimeout((int)$page['cache_timeout']) ?? PageLifetime::fromTimeout((int)$this->page($defaultUid)['cache_timeout']);
        if ($maxAge !== null && PageLifetime::sentTo($target)) {
            $document['cache'] = PageLifetime::property($maxAge);
        }

        $starttime = (int)$page['starttime'];
        $endtime = (int)$page['endtime'];
        if ($starttime > $this->now()) {
            throw NotPublishable::startsLater($starttime);
        }
        if ($endtime > 0 && $endtime <= $this->now()) {
            throw NotPublishable::ended($endtime);
        }

        return new PageDocument(new RecordReference('pages', $pageUid, $language), $site->getIdentifier(), $id, $document);
    }

    /**
     * The path segment of a language other than the default: its base must be one segment on the
     * domain of the site's default language, as `/en/`.
     */
    private function languageSegment(Site $site, SiteLanguage $language): string
    {
        return LanguagePath::segment($site, $language) ?? throw NotPublishable::languageWithoutPath($language->getTitle());
    }

    private function now(): int
    {
        $now = $this->context->getPropertyFromAspect('date', 'timestamp');

        return is_int($now) ? $now : time();
    }

    /**
     * @return array{pid: int|string, sys_language_uid: int|string, l10n_parent: int|string, t3ver_wsid: int|string, t3ver_oid: int|string, doktype: int|string, hidden: int|string, title: string, slug: string, description: string, starttime: int|string, endtime: int|string, shortcut: int|string, shortcut_mode: int|string, cache_timeout: int|string}
     */
    private function page(int $uid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $row = $queryBuilder
            ->select('pid', 'sys_language_uid', 'l10n_parent', 't3ver_wsid', 't3ver_oid', 'doktype', 'hidden', 'title', 'slug', 'description', 'starttime', 'endtime', 'shortcut', 'shortcut_mode', 'cache_timeout')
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
            'l10n_parent' => self::intOrString($row['l10n_parent'] ?? 0),
            't3ver_wsid' => self::intOrString($row['t3ver_wsid'] ?? 0),
            't3ver_oid' => self::intOrString($row['t3ver_oid'] ?? 0),
            'doktype' => self::intOrString($row['doktype'] ?? 0),
            'hidden' => self::intOrString($row['hidden'] ?? 0),
            'title' => self::string($row['title'] ?? ''),
            'slug' => self::string($row['slug'] ?? ''),
            'description' => self::string($row['description'] ?? ''),
            'starttime' => self::intOrString($row['starttime'] ?? 0),
            'endtime' => self::intOrString($row['endtime'] ?? 0),
            'shortcut' => self::intOrString($row['shortcut'] ?? 0),
            'shortcut_mode' => self::intOrString($row['shortcut_mode'] ?? 0),
            'cache_timeout' => self::intOrString($row['cache_timeout'] ?? 0),
        ];
    }

    /**
     * The redirect of a shortcut, null for other pages: the selected page by its Fortlet id (in the
     * language of a translation), the parent on the target, or the first child the target holds.
     * The target follows a selected page that is a shortcut itself.
     *
     * @param array{doktype: int|string, shortcut: int|string, shortcut_mode: int|string} $page the default page
     * @return array{page: string}|array{firstChild: true}|null
     * @throws NotPublishable
     */
    private function redirect(array $page, Site $site, string $namespace, ?string $parentId, int $language, string $languageTitle = ''): ?array
    {
        if ((int)$page['doktype'] !== PageChain::SHORTCUT) {
            return null;
        }
        $mode = (int)$page['shortcut_mode'];
        $selected = (int)$page['shortcut'];
        if ($mode === self::MODE_PARENT) {
            return ['page' => $parentId ?? throw NotPublishable::shortcutTargetMissing()];
        }
        if ($mode === self::MODE_SELECTED && $selected > 0) {
            return ['page' => $this->idGenerator->forUid($namespace, 'pages', $this->selectedPage($selected, $site, $language, $languageTitle))];
        }

        // first subpage, random subpage (a target cannot choose at random), or no page selected
        return ['firstChild' => true];
    }

    /**
     * The uid of the selected page of a shortcut, or of its translation in the language.
     *
     * @throws NotPublishable if the page does not exist, belongs to another site or has no translation
     */
    private function selectedPage(int $uid, Site $site, int $language, string $languageTitle): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $exists = $queryBuilder
            ->count('uid')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, \Doctrine\DBAL\ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchOne();
        if (Tca::int($exists) === 0) {
            throw NotPublishable::shortcutTargetMissing();
        }
        try {
            $targetSite = $this->siteFinder->getSiteByPageId($uid);
        } catch (SiteNotFoundException) {
            throw NotPublishable::shortcutToOtherSite();
        }
        if ($targetSite->getIdentifier() !== $site->getIdentifier()) {
            throw NotPublishable::shortcutToOtherSite();
        }
        if ($language === 0) {
            return $uid;
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $translation = $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($uid, \Doctrine\DBAL\ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($language, \Doctrine\DBAL\ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('hidden', 0),
                $queryBuilder->expr()->eq('t3ver_wsid', 0),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
        $translationUid = Tca::int($translation);
        if ($translationUid <= 0) {
            throw NotPublishable::shortcutTargetNotTranslated($languageTitle);
        }

        return $translationUid;
    }

    private function site(int $pageUid): Site
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageUid);
        } catch (SiteNotFoundException) {
            throw NotPublishable::noSite();
        }
    }

    /**
     * Uid of the nearest page above that is not a folder or spacer.
     *
     * @throws NotPublishable if a page above is hidden, outside its start and end time, or of a
     *     type that is not published
     */
    private function parent(int $pageUid, Site $site): int
    {
        $chain = $this->chainReader->read($pageUid, $site->getRootPageId());
        if ($chain === null) {
            throw NotPublishable::noSite();
        }
        $blocking = $chain->blocking($this->now());
        if ($blocking !== null) {
            throw match (true) {
                in_array($blocking->doktype, PageChain::NOT_PUBLISHED_TYPES, true) => NotPublishable::ancestorType($blocking->title),
                $blocking->hidden => NotPublishable::hiddenAncestor($blocking->title),
                $blocking->starttime > $this->now() => NotPublishable::ancestorStartsLater($blocking->title, $blocking->starttime),
                default => NotPublishable::ancestorEnded($blocking->title, $blocking->endtime),
            };
        }

        return $chain->parent()->uid ?? $site->getRootPageId();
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
        return LocaleFormat::of($site->getDefaultLanguage());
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
