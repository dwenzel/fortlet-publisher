<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Module;

use Dwenzel\FortletPublisher\Status\PageStatus;

/**
 * The states the publishing module counts and filters by. A page has one of the first four
 * on a target, and may be queued or waiting there in addition.
 */
enum ListState: string
{
    case NotPublished = 'notPublished';
    case Published = 'published';
    case Edited = 'edited';
    case Failed = 'failed';
    case Queued = 'queued';
    case Waiting = 'waiting';

    /**
     * @return list<self>
     */
    public static function of(?PageStatus $status): array
    {
        if ($status === null) {
            return [self::NotPublished];
        }
        $states = [self::from($status->state()->value)];
        if ($status->queued !== null) {
            $states[] = self::Queued;
        }
        if ($status->isWaiting()) {
            $states[] = self::Waiting;
        }

        return $states;
    }

    /**
     * @param list<string> $values
     * @return list<self>
     */
    public static function fromValues(array $values): array
    {
        $states = [];
        foreach ($values as $value) {
            $state = self::tryFrom($value);
            if ($state !== null && !in_array($state, $states, true)) {
                $states[] = $state;
            }
        }

        return $states;
    }
}
