<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Publication;

/**
 * A TYPO3 record as the source of a publication. Stays in the local
 * database; it is never sent to a target.
 */
final readonly class RecordReference
{
    public function __construct(
        public string $table,
        public int $uid,
        public int $language = 0,
    ) {
        if ($table === '' || $uid <= 0) {
            throw new \InvalidArgumentException('A record reference needs a table and a positive uid', 1797762101);
        }
    }
}
