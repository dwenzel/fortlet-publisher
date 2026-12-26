<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

/**
 * All converters, by name. A converter of the installation replaces a built-in one
 * with the same name.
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
        // built-in converters first, so that one of the installation with the same name replaces it
        $builtIn = [];
        $installation = [];
        foreach ($converters as $converter) {
            if (self::isBuiltIn($converter)) {
                $builtIn[$converter->name()] = $converter;
            } else {
                $installation[$converter->name()] = $converter;
            }
        }
        $this->converters = [...$builtIn, ...$installation];
    }

    private static function isBuiltIn(Converter $converter): bool
    {
        $class = new \ReflectionClass($converter);

        return !$class->isAnonymous() && $class->getNamespaceName() === __NAMESPACE__;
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
