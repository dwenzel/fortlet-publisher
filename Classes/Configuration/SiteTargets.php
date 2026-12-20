<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Configuration;

/**
 * The targets of one site: the usable ones in configured order, and the
 * reasons why other entries cannot be used.
 */
final readonly class SiteTargets
{
    /**
     * @param list<Target> $targets
     * @param list<TargetConfigurationError> $errors
     */
    public function __construct(
        public string $siteIdentifier,
        public ?string $idNamespace,
        public array $targets,
        public array $errors,
    ) {}

    public function get(string $identifier): ?Target
    {
        foreach ($this->targets as $target) {
            if ($target->identifier === $identifier) {
                return $target;
            }
        }

        return null;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }
}
