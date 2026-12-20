<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Shared;

/**
 * A computed shared document and the warnings of its source, each as a sentence.
 * A warning does not stop the publication.
 */
final readonly class SharedDocument
{
    /**
     * @param array<string, mixed> $data
     * @param list<string> $warnings
     */
    public function __construct(
        public array $data,
        public array $warnings = [],
    ) {}
}
