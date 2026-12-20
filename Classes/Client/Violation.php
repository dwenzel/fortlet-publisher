<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Client;

/**
 * One reason why a target rejected data: where (a JSON Pointer into the
 * sent document) and what.
 */
final readonly class Violation
{
    public function __construct(
        public string $location,
        public string $message,
    ) {}
}
