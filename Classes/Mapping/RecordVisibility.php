<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use TYPO3\CMS\Core\Context\Context;

/**
 * Whether a record is visible to every visitor now, by the enable fields
 * its table defines in TCA, and if not, why.
 */
final readonly class RecordVisibility
{
    public const HIDDEN = 'hidden';
    public const SCHEDULED = 'scheduled';
    public const RESTRICTED = 'restricted';

    public function __construct(
        private Context $context,
    ) {}

    /**
     * @param array<string, mixed> $record
     * @return self::HIDDEN|self::SCHEDULED|self::RESTRICTED|null
     */
    public function leftOutReason(string $table, array $record): ?string
    {
        $enableColumns = Tca::ctrl($table)['enablecolumns'] ?? null;
        $enableColumns = is_array($enableColumns) ? $enableColumns : [];
        $field = static fn(string $key): ?string => is_string($enableColumns[$key] ?? null) ? $enableColumns[$key] : null;

        $disabled = $field('disabled');
        if ($disabled !== null && Tca::int($record[$disabled] ?? null) !== 0) {
            return self::HIDDEN;
        }
        $now = Tca::int($this->context->getPropertyFromAspect('date', 'timestamp'));
        $start = $field('starttime');
        if ($start !== null && Tca::int($record[$start] ?? null) > $now) {
            return self::SCHEDULED;
        }
        $end = $field('endtime');
        $endTime = $end !== null ? Tca::int($record[$end] ?? null) : 0;
        if ($endTime > 0 && $endTime <= $now) {
            return self::SCHEDULED;
        }
        $groups = $field('fe_group');
        if ($groups !== null) {
            $value = $record[$groups] ?? '';
            $restricted = array_filter(
                array_map('trim', explode(',', is_scalar($value) ? (string)$value : '')),
                // 0: no restriction; -1: shown to visitors who are not logged in
                static fn(string $group): bool => $group !== '' && $group !== '0' && $group !== '-1',
            );
            if ($restricted !== []) {
                return self::RESTRICTED;
            }
        }

        return null;
    }
}
