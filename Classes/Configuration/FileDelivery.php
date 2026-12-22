<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Configuration;

/**
 * How a target receives the files that published data names.
 */
enum FileDelivery: string
{
    /** Absolute addresses on a file host. */
    case External = 'external';
    /** Uploaded to the target, named by their managed address. */
    case Upload = 'upload';
}
