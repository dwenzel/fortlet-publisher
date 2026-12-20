<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Publication;

enum PublicationKind: string
{
    /** A page with its embedded items. */
    case Page = 'page';
    /** An independent item. */
    case Item = 'item';
}
