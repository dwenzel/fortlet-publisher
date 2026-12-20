<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Configuration;

/**
 * A menu list of the mapping file: its name, the source that computes it and the options
 * as the source configured them.
 */
final readonly class MenuListMapping
{
    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        public string $location,
        public string $name,
        public string $source,
        public array $options,
    ) {}
}
