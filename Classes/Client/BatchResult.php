<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Client;

/**
 * The answer to a batch request: one outcome per entry, in the order sent, and the failure of
 * the request as a whole if there was one (then every entry has that outcome).
 */
final readonly class BatchResult
{
    /**
     * @param list<Outcome> $outcomes
     */
    public function __construct(
        public array $outcomes,
        public ?Outcome $requestFailure = null,
    ) {}

    public static function failed(int $entries, Outcome $failure): self
    {
        return new self(array_fill(0, $entries, $failure), $failure);
    }
}
