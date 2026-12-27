<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Module;

/**
 * What a row of the publishing module's tree stands for.
 */
enum RowKind: string
{
    /** a listed page that matches the filter, or any listed page without a filter */
    case Page = 'page';
    /** with a filter, a listed page above a matching page that does not match itself */
    case Context = 'context';
    /** a page of a type that is never published, or a page without a translation in the language */
    case Structure = 'structure';

    public function isDimmed(): bool
    {
        return $this !== self::Page;
    }
}
