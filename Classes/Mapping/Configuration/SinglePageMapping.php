<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Configuration;

/**
 * An entry of `pages.single`: the type, data and slots of one page, named by a site
 * setting that holds its id or by the id itself.
 */
final readonly class SinglePageMapping
{
    public function __construct(
        public string $name,
        public ?string $setting,
        public ?int $page,
        public TypeMapping $mapping,
    ) {}
}
