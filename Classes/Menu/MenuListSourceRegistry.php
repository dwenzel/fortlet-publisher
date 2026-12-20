<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Menu;

/**
 * All sources of menu lists, by name.
 */
final readonly class MenuListSourceRegistry
{
    /** @var array<string, MenuListSource> */
    private array $sources;

    /**
     * @param iterable<MenuListSource> $sources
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

    public function get(string $name): MenuListSource
    {
        return $this->sources[$name]
            ?? throw new \InvalidArgumentException(sprintf('There is no source of menu lists "%s"', $name), 1797790101);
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
