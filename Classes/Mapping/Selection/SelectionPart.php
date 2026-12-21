<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Selection;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * A part of a selection computed from the element: a fixed value or a property mapping,
 * with the value used when the computed one is empty.
 */
final readonly class SelectionPart
{
    public function __construct(
        public PropertyMapping $mapping,
        public mixed $otherwise = null,
    ) {}
}
