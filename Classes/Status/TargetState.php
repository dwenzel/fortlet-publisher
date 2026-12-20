<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Status;

/**
 * The state of a page on one target, as the backend shows it.
 */
enum TargetState: string
{
    case NotPublished = 'notPublished';
    case Published = 'published';
    case Edited = 'edited';
    case Failed = 'failed';
}
