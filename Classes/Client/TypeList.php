<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Client;

/**
 * The page and item types a target defines, with the names of their slots.
 */
final readonly class TypeList
{
    /**
     * @param array<string, array<string, list<string>>> $slots slot names by kind ("page", "item") and type name
     */
    public function __construct(
        private array $slots,
    ) {}

    /**
     * From the answer of GET /api/v1/types: [{name, kind, slots: {name: options}}].
     */
    public static function fromSummaries(mixed $summaries): self
    {
        $slots = [];
        foreach (is_array($summaries) ? $summaries : [] as $summary) {
            if (!is_array($summary) || !is_string($summary['name'] ?? null) || !is_string($summary['kind'] ?? null)) {
                continue;
            }
            $names = is_array($summary['slots'] ?? null) ? array_map('strval', array_keys($summary['slots'])) : [];
            $slots[$summary['kind']][$summary['name']] = $names;
        }

        return new self($slots);
    }

    public function has(string $kind, string $name): bool
    {
        return isset($this->slots[$kind][$name]);
    }

    public function hasSlot(string $kind, string $name, string $slot): bool
    {
        return in_array($slot, $this->slots[$kind][$name] ?? [], true);
    }
}
