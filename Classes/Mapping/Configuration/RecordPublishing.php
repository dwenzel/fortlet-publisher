<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Configuration;

/**
 * How the records of a `records` entry are published (its option `publish`).
 */
enum RecordPublishing: string
{
    /** sent with the published pages that refer to it, removed when none does */
    case WithPages = 'withPages';

    /** published and removed by editors, as pages are; also sent with pages that need it */
    case Own = 'own';
}
