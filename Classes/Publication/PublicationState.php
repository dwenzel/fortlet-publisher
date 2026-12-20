<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Publication;

enum PublicationState: string
{
    case NotPublished = 'not_published';
    case Published = 'published';
    /** Published, but the record's current data differs from what was sent. */
    case Changed = 'changed';
}
