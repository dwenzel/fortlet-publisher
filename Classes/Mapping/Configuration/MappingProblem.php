<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Configuration;

final readonly class MappingProblem
{
    public function __construct(
        public string $location,
        public string $message,
    ) {}

    public function __toString(): string
    {
        return ($this->location === '' ? '' : $this->location . ': ') . $this->message;
    }
}
