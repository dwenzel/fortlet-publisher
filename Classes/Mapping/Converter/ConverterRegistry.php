<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

/**
 * All converters, by name.
 */
final readonly class ConverterRegistry
{
    /** @var array<string, Converter> */
    private array $converters;

    /**
     * @param iterable<Converter> $converters
     */
    public function __construct(iterable $converters)
    {
        $byName = [];
        foreach ($converters as $converter) {
            $byName[$converter->name()] = $converter;
        }
        $this->converters = $byName;
    }

    public function has(string $name): bool
    {
        return isset($this->converters[$name]);
    }

    public function get(string $name): Converter
    {
        return $this->converters[$name]
            ?? throw new \InvalidArgumentException(sprintf('There is no converter "%s"', $name), 1797770101);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $names = array_keys($this->converters);
        sort($names);

        return $names;
    }
}
