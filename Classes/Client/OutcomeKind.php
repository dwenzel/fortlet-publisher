<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Client;

enum OutcomeKind: string
{
    case Success = 'success';
    /** The target rejected the data; the violations say why. */
    case Rejected = 'rejected';
    case NotAuthorised = 'not_authorised';
    /** For example an item that is embedded in a page and cannot be written on its own. */
    case Conflict = 'conflict';
    /** Transport errors, timeouts, server errors and unexpected answers. */
    case Failed = 'failed';
}
