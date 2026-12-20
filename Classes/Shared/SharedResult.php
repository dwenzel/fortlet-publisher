<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Shared;

use Dwenzel\FortletPublisher\Client\Outcome;

/**
 * What happened to one shared document for one locale (null: every locale) on a target,
 * with the warnings of its source.
 */
final readonly class SharedResult
{
    public function __construct(
        public string $target,
        public string $name,
        public ?string $locale,
        public Outcome $outcome,
        /** @var list<string> */
        public array $warnings = [],
    ) {}

    public function label(): string
    {
        return $this->name . ($this->locale !== null ? ' (' . $this->locale . ')' : '');
    }
}
