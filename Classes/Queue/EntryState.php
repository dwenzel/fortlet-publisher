<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Queue;

enum EntryState: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
