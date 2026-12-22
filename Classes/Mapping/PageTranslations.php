<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;

/**
 * The live translations of a page.
 */
final readonly class PageTranslations
{
    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * @param list<int>|null $languages the languages to look in; null for all
     * @return array<int, int> translation uid by language, in the order of the languages
     */
    public function of(int $defaultUid, ?array $languages = null): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $expr = $queryBuilder->expr();
        $rows = $queryBuilder
            ->select('uid', 'sys_language_uid')
            ->from('pages')
            ->where(
                $expr->eq('l10n_parent', $queryBuilder->createNamedParameter($defaultUid, \Doctrine\DBAL\ParameterType::INTEGER)),
                $expr->gt('sys_language_uid', 0),
                $expr->eq('t3ver_wsid', 0),
            )
            ->orderBy('sys_language_uid')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
        $translations = [];
        foreach ($rows as $row) {
            $language = Tca::int($row['sys_language_uid'] ?? null);
            if ($languages === null || in_array($language, $languages, true)) {
                $translations[$language] ??= Tca::int($row['uid'] ?? null);
            }
        }

        return $translations;
    }
}
