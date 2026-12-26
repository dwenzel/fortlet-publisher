<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Client;

/**
 * The result of one request to a target.
 */
final readonly class Outcome
{
    /**
     * @param list<Violation> $violations
     */
    private function __construct(
        public OutcomeKind $kind,
        public ?int $statusCode,
        public string $message,
        public array $violations = [],
    ) {}

    public static function success(int $statusCode): self
    {
        return new self(OutcomeKind::Success, $statusCode, '');
    }

    /**
     * @param list<Violation> $violations
     */
    public static function rejected(int $statusCode, string $message, array $violations = []): self
    {
        return new self(OutcomeKind::Rejected, $statusCode, $message, $violations);
    }

    public static function notAuthorised(int $statusCode, string $message): self
    {
        return new self(OutcomeKind::NotAuthorised, $statusCode, $message);
    }

    public static function conflict(int $statusCode, string $message): self
    {
        return new self(OutcomeKind::Conflict, $statusCode, $message);
    }

    public static function failed(?int $statusCode, string $message): self
    {
        return new self(OutcomeKind::Failed, $statusCode, $message);
    }

    /**
     * "kind: message", with the first three violations in brackets and the number of further
     * ones, for logs and the reasons of failed job entries.
     */
    public function reason(): string
    {
        [$shown, $more] = Violation::summary($this->violations);
        if ($more > 0) {
            $shown .= sprintf('; and %d more', $more);
        }
        $reason = $this->kind->value . ': ' . $this->message;

        return $shown === '' ? $reason : $reason . ' [' . $shown . ']';
    }

    public function isSuccess(): bool
    {
        return $this->kind === OutcomeKind::Success;
    }
}
