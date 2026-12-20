<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Configuration;

/**
 * A reason why a target, or all targets of a site, cannot be used.
 *
 * The message never contains configured values other than the identifier.
 */
final readonly class TargetConfigurationError
{
    public function __construct(
        public string $siteIdentifier,
        public ?string $targetIdentifier,
        public string $message,
    ) {}

    public function __toString(): string
    {
        $subject = $this->targetIdentifier === null
            ? sprintf('Site "%s"', $this->siteIdentifier)
            : sprintf('Target "%s" of site "%s"', $this->targetIdentifier, $this->siteIdentifier);

        return $subject . ': ' . $this->message;
    }
}
