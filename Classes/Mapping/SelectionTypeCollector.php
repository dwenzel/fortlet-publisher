<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

/**
 * Collects the types the selections of a document pick while it is mapped, so they can be
 * checked against the target like the types the document uses itself. Collections nest:
 * a type counts for every collection open when it is reported.
 */
final class SelectionTypeCollector
{
    /** @var list<array<string, array{'page'|'item', string}>> */
    private array $open = [];

    /**
     * @template T
     * @param \Closure(): T $operation
     * @return array{T, list<array{'page'|'item', string}>} the result, and the kinds and names of the types
     */
    public function collect(\Closure $operation): array
    {
        $this->open[] = [];
        $level = array_key_last($this->open);
        try {
            $result = $operation();
            $collected = $this->open[$level];
        } finally {
            array_splice($this->open, $level);
        }
        ksort($collected);

        return [$result, array_values($collected)];
    }

    /**
     * @param 'page'|'item' $kind
     */
    public function type(string $kind, string $type): void
    {
        foreach (array_keys($this->open) as $level) {
            $this->open[$level][$kind . ':' . $type] = [$kind, $type];
        }
    }
}
