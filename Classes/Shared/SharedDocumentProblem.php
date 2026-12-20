<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Shared;

/**
 * A shared document that cannot be computed; the message says why.
 */
final class SharedDocumentProblem extends \RuntimeException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 1797790001);
    }
}
