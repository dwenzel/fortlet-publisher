<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Selection;

/**
 * Compares a property of the picked content with a value: `equals`, `in`, `from` or `to`.
 */
final readonly class SelectionFilter
{
    public const OPERATORS = ['equals', 'in', 'from', 'to'];

    /**
     * @param value-of<self::OPERATORS> $operator
     */
    public function __construct(
        public string $property,
        public string $operator,
        public SelectionPart $value,
    ) {}
}
