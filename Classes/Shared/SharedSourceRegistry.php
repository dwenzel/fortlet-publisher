<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Shared;

/**
 * All sources of shared documents, by name.
 */
final readonly class SharedSourceRegistry
{
    /** @var array<string, SharedSource> */
    private array $sources;

    /**
     * @param iterable<SharedSource> $sources
     */
    public function __construct(iterable $sources)
    {
        $byName = [];
        foreach ($sources as $source) {
            $byName[$source->name()] = $source;
        }
        $this->sources = $byName;
    }

    public function has(string $name): bool
    {
        return isset($this->sources[$name]);
    }

    public function get(string $name): SharedSource
    {
        return $this->sources[$name]
            ?? throw new \InvalidArgumentException(sprintf('There is no source of shared documents "%s"', $name), 1797790002);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $names = array_keys($this->sources);
        sort($names);

        return $names;
    }
}
