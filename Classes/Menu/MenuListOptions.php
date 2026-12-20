<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Menu;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * The options of a menu list in the mapping file, for a source to read and check. Options
 * that compute a value are properties in the syntax of data properties; problems are
 * reported with their location, like every other problem of the mapping file.
 */
final readonly class MenuListOptions
{
    /**
     * @param array<array-key, mixed> $values the options, without `as`
     * @param \Closure(mixed, string): PropertyMapping $property
     * @param \Closure(string, string): void $problem
     */
    public function __construct(
        public array $values,
        public string $location,
        private \Closure $property,
        private \Closure $problem,
    ) {}

    public function property(mixed $value, string $location): PropertyMapping
    {
        return ($this->property)($value, $location);
    }

    public function problem(string $location, string $message): void
    {
        ($this->problem)($location, $message);
    }

    /**
     * Reports every option not in $allowed.
     *
     * @param list<string> $allowed
     */
    public function allow(array $allowed, string $source): void
    {
        foreach (array_keys($this->values) as $key) {
            if (!in_array((string)$key, $allowed, true)) {
                $this->problem(
                    $this->location . '.' . $key,
                    sprintf('the source "%s" has no option "%s"; options: %s', $source, $key, implode(', ', $allowed)),
                );
            }
        }
    }
}
