<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Configuration;

/**
 * How one data property is computed: from a field by a converter, or a fixed value.
 */
final readonly class PropertyMapping
{
    /**
     * @param array<string, mixed> $options further keys of the property, read by its converter
     */
    public function __construct(
        public string $location,
        public ?string $field,
        public string $converter,
        public array $options = [],
        public bool $fixed = false,
        public mixed $value = null,
    ) {}

    public function option(string $name): mixed
    {
        return $this->options[$name] ?? null;
    }
}
