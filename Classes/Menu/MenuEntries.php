<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Menu;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\EndTimeRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendGroupRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\StartTimeRestriction;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;

/**
 * Menu entries from pages, as TYPO3's menus show them to a visitor who is not logged in:
 * only pages that are visible at this moment and not kept out of menus; no folders,
 * spacers, recyclers or backend sections. A shortcut becomes its target with the
 * shortcut's title, a link page a link (or a reference when it points to a page), every
 * other page a reference by its Fortlet id; the target then shows the page's own title.
 */
final readonly class MenuEntries
{
    /** Spacer, folder, recycler and backend section */
    private const LEFT_OUT = [199, 254, 255, 6];
    private const LINK = 3;
    private const SHORTCUT = 4;
    private const SHORTCUT_FIRST_SUBPAGE = 1;
    private const SHORTCUT_PARENT = 3;
    private const SHORTCUT_SELECTED = 0;
    private const MAX_SHORTCUTS = 20;
    /** The link of a link page: `link` in TYPO3 14, `url` before */
    private const LINK_FIELDS = ['link', 'url'];

    public function __construct(
        private ConnectionPool $connectionPool,
        private FortletIdGenerator $idGenerator,
        private LinkService $linkService,
        private TypoLinkCodecService $typoLinkCodec,
    ) {}

    /**
     * The entries of the subpages of a folder, in their order.
     *
     * @param list<int> $languages the languages to look the pages up in, in order: a page without
     *     a visible version in them is left out
     * @return list<array<string, string>>
     */
    public function ofFolder(int $folderUid, string $namespace, array $languages = [0]): array
    {
        if ($folderUid <= 0) {
            return [];
        }
        $queryBuilder = $this->visible();
        $rows = $queryBuilder
            ->select('*')
            ->from('pages')
            ->andWhere(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($folderUid, ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('nav_hide', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)),
            )
            ->orderBy('sorting')
            ->executeQuery()
            ->fetchAllAssociative();
        $entries = [];
        foreach ($rows as $row) {
            $entry = $this->entry($row, $namespace, $languages);
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * The entry of one page, or null when the page is left out.
     *
     * @param list<int> $languages
     * @return array<string, string>|null
     */
    public function ofPage(int $pageUid, string $namespace, array $languages = [0]): ?array
    {
        $row = $this->visiblePage($pageUid, true);

        return $row === null ? null : $this->entry($row, $namespace, $languages);
    }

    /**
     * @param array<string, mixed> $row the page in the default language
     * @param list<int> $languages
     * @return array<string, string>|null
     */
    private function entry(array $row, string $namespace, array $languages): ?array
    {
        $doktype = self::int($row['doktype'] ?? 0);
        if (in_array($doktype, self::LEFT_OUT, true)) {
            return null;
        }
        $version = $this->version($row, $languages, true);
        if ($version === null) {
            return null;
        }
        $title = self::title($version);
        if ($doktype === self::SHORTCUT) {
            $target = $this->shortcutTarget($row);
            $id = $target === null ? null : $this->pageId($namespace, $target, $languages);

            return $id === null ? null : ['page' => $id, 'title' => $title];
        }
        if ($doktype === self::LINK) {
            return $this->link(self::linkOf($version) !== '' ? self::linkOf($version) : self::linkOf($row), $title, $namespace, $languages);
        }

        return ['page' => $this->id($namespace, self::int($version['uid'] ?? 0))];
    }

    /**
     * The page in the first of the languages it has a visible version in: the page itself for
     * the default language, else its translation; null if there is none.
     *
     * @param array<string, mixed> $row
     * @param list<int> $languages
     * @return array<string, mixed>|null
     */
    private function version(array $row, array $languages, bool $inMenus): ?array
    {
        foreach ($languages as $language) {
            if ($language <= 0) {
                return $row;
            }
            $queryBuilder = $this->visible($language);
            $queryBuilder
                ->select('*')
                ->from('pages')
                ->andWhere($queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter(self::int($row['uid'] ?? 0), ParameterType::INTEGER)));
            if ($inMenus) {
                $queryBuilder->andWhere($queryBuilder->expr()->eq('nav_hide', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)));
            }
            $translation = $queryBuilder->orderBy('uid')->setMaxResults(1)->executeQuery()->fetchAssociative();
            if (is_array($translation)) {
                return $translation;
            }
        }

        return null;
    }

    /**
     * The id of the version of a visible page in the languages; null if it has none.
     *
     * @param list<int> $languages
     */
    private function pageId(string $namespace, int $uid, array $languages): ?string
    {
        if ($languages === [0]) {
            return $this->id($namespace, $uid);
        }
        $row = $this->visiblePage($uid, false);
        $version = $row === null ? null : $this->version($row, $languages, false);

        return $version === null ? null : $this->id($namespace, self::int($version['uid'] ?? 0));
    }

    /**
     * A link page as TYPO3 links it: to a page of the site, or to an address outside it.
     *
     * @param list<int> $languages
     * @return array<string, string>|null
     */
    private function link(string $link, string $title, string $namespace, array $languages): ?array
    {
        $parameter = trim($this->typoLinkCodec->decode($link)['url']);
        if ($parameter === '') {
            return null;
        }
        try {
            $target = $this->linkService->resolve($parameter);
        } catch (\Throwable) {
            return null;
        }
        if (($target['type'] ?? null) === LinkService::TYPE_PAGE) {
            $uid = self::int($target['pageuid'] ?? 0);
            $id = $this->visiblePage($uid, false) === null ? null : $this->pageId($namespace, $uid, $languages);

            return $id === null ? null : ['page' => $id, 'title' => $title];
        }
        if (($target['type'] ?? null) === LinkService::TYPE_URL && is_string($target['url'] ?? null) && $target['url'] !== '') {
            return ['url' => $target['url'], 'title' => $title];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function linkOf(array $row): string
    {
        foreach (self::LINK_FIELDS as $field) {
            if (is_string($row[$field] ?? null) && trim($row[$field]) !== '') {
                return trim($row[$field]);
            }
        }

        return '';
    }

    /**
     * The page a shortcut leads to, following shortcuts to shortcuts; null if there is none.
     *
     * @param array<string, mixed> $shortcut
     */
    private function shortcutTarget(array $shortcut): ?int
    {
        $current = $shortcut;
        for ($step = 0; $step < self::MAX_SHORTCUTS; $step++) {
            $selected = self::int($current['shortcut'] ?? 0);
            $target = match (self::int($current['shortcut_mode'] ?? 0)) {
                self::SHORTCUT_SELECTED => $selected > 0 ? $this->visiblePage($selected, false) : null,
                self::SHORTCUT_FIRST_SUBPAGE => $this->firstSubpage($selected > 0 ? $selected : self::int($current['uid'] ?? 0)),
                self::SHORTCUT_PARENT => $this->visiblePage(self::int($current['pid'] ?? 0), false),
                default => null,
            };
            if ($target === null) {
                return null;
            }
            if (self::int($target['doktype'] ?? 0) !== self::SHORTCUT) {
                return in_array(self::int($target['doktype'] ?? 0), [...self::LEFT_OUT, self::LINK], true)
                    ? null
                    : self::int($target['uid'] ?? 0);
            }
            $current = $target;
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function firstSubpage(int $parent): ?array
    {
        $queryBuilder = $this->visible();
        $row = $queryBuilder
            ->select('*')
            ->from('pages')
            ->andWhere(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($parent, ParameterType::INTEGER)),
                $queryBuilder->expr()->notIn('doktype', $queryBuilder->createNamedParameter([199, 254], ArrayParameterType::INTEGER)),
            )
            ->orderBy('sorting')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function visiblePage(int $uid, bool $inMenus): ?array
    {
        if ($uid <= 0) {
            return null;
        }
        $queryBuilder = $this->visible();
        $queryBuilder
            ->select('*')
            ->from('pages')
            ->andWhere($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, ParameterType::INTEGER)));
        if ($inMenus) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('nav_hide', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)));
        }
        $row = $queryBuilder->executeQuery()->fetchAssociative();

        return is_array($row) ? $row : null;
    }

    /**
     * Live pages of a language, the default one unless given, that a visitor who is not logged in
     * sees now.
     */
    private function visible(int $language = 0): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new HiddenRestriction())
            ->add(new StartTimeRestriction())
            ->add(new EndTimeRestriction())
            ->add(new FrontendGroupRestriction([0, -1]));
        $queryBuilder->where(
            $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($language, ParameterType::INTEGER)),
            $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)),
        );

        return $queryBuilder;
    }

    private function id(string $namespace, int $uid): string
    {
        return $this->idGenerator->forUid($namespace, 'pages', $uid);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function title(array $row): string
    {
        $navTitle = is_scalar($row['nav_title'] ?? null) ? trim((string)$row['nav_title']) : '';

        return $navTitle !== '' ? $navTitle : (is_scalar($row['title'] ?? null) ? (string)$row['title'] : '');
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int)$value : 0;
    }
}
