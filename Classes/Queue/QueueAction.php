<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Queue;

enum QueueAction: string
{
    case Publish = 'publish';
    case Remove = 'remove';
}
