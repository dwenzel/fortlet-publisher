<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

/**
 * Marks a converter that computes its value without a field of its own: a property using it
 * names no field, and the converter receives null as value.
 */
interface ReadsNoField {}
