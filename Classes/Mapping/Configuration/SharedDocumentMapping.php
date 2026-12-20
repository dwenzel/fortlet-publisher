<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Configuration;

/**
 * A shared document of a site, as the mapping file lists it under `shared`.
 */
final readonly class SharedDocumentMapping
{
    /**
     * @param array<array-key, mixed> $options the keys besides `as` and `perLanguage`
     */
    public function __construct(
        public string $location,
        public string $name,
        public string $source,
        public bool $perLanguage = true,
        public array $options = [],
    ) {}
}
