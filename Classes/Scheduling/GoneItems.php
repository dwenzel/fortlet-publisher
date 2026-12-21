<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Scheduling;

use Doctrine\DBAL\ArrayParameterType;
use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Publication\Publication;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Finds the independent items on a target whose records are gone: missing or deleted,
 * hidden, past their end time, or of a table the site's mapping file no longer maps.
 * A record waiting for its start time or restricted to user groups is not gone.
 *
 * A site whose mapping file is missing or invalid has no gone items: a broken file
 * must not remove every item.
 */
final readonly class GoneItems
{
    private const CHUNK = 500;

    public function __construct(
        private PublicationRepository $publications,
        private MappingRegistry $mappings,
        private ConnectionPool $connectionPool,
        private Context $context,
    ) {}

    /**
     * @return list<Publication> item publications to remove, in the order of their records
     */
    public function select(Site $site, string $targetIdentifier): array
    {
        try {
            $mapping = $this->mappings->forSite($site);
        } catch (InvalidMappingFile) {
            return [];
        }
        if ($mapping === null) {
            return [];
        }
        $byTable = [];
        foreach ($this->publications->findByTarget($site->getIdentifier(), $targetIdentifier) as $publication) {
            if ($publication->kind === PublicationKind::Item && $publication->isPublished()) {
                $byTable[$publication->source->table][$publication->source->uid] = $publication;
            }
        }
        $gone = [];
        foreach ($byTable as $table => $publications) {
            if ($mapping->forTable($table) === null || !Tca::exists($table)) {
                $gone = [...$gone, ...array_values($publications)];
                continue;
            }
            $present = $this->present($table, array_keys($publications));
            foreach ($publications as $uid => $publication) {
                if (!isset($present[$uid])) {
                    $gone[] = $publication;
                }
            }
        }

        return $gone;
    }

    /**
     * The uids of the records that exist and are neither deleted, hidden nor ended.
     *
     * @param list<int> $uids
     * @return array<int, true>
     */
    private function present(string $table, array $uids): array
    {
        $deleted = Tca::ctrlField($table, 'delete');
        $enableColumns = Tca::ctrl($table)['enablecolumns'] ?? [];
        $enableColumns = is_array($enableColumns) ? $enableColumns : [];
        $disabled = is_string($enableColumns['disabled'] ?? null) ? $enableColumns['disabled'] : null;
        $endtime = is_string($enableColumns['endtime'] ?? null) ? $enableColumns['endtime'] : null;
        $now = $this->now();

        $present = [];
        foreach (array_chunk($uids, self::CHUNK) as $chunk) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
            $queryBuilder->getRestrictions()->removeAll();
            $expr = $queryBuilder->expr();
            $queryBuilder
                ->select('uid')
                ->from($table)
                ->where($expr->in('uid', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)));
            if ($deleted !== null) {
                $queryBuilder->andWhere($expr->eq($deleted, 0));
            }
            if ($disabled !== null) {
                $queryBuilder->andWhere($expr->eq($disabled, 0));
            }
            if ($endtime !== null) {
                $queryBuilder->andWhere($expr->or(
                    $expr->eq($endtime, 0),
                    $expr->gt($endtime, $queryBuilder->createNamedParameter($now)),
                ));
            }
            foreach ($queryBuilder->executeQuery()->fetchFirstColumn() as $uid) {
                $present[Tca::int($uid)] = true;
            }
        }

        return $present;
    }

    private function now(): int
    {
        $now = $this->context->getPropertyFromAspect('date', 'timestamp');

        return is_int($now) ? $now : time();
    }
}
