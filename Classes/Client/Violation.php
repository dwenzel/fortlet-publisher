<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Client;

/**
 * One reason why a target rejected data: where (a JSON Pointer into the
 * sent document) and what.
 */
final readonly class Violation
{
    public function __construct(
        public string $location,
        public string $message,
    ) {}

    /**
     * The first violations as "location: message", separated by "; ", and the number of
     * further ones.
     *
     * @param list<self> $violations
     * @return array{string, int}
     */
    public static function summary(array $violations, int $shown = 3): array
    {
        return [
            implode('; ', array_map(
                static fn(self $violation): string => $violation->location === '' ? $violation->message : $violation->location . ': ' . $violation->message,
                array_slice($violations, 0, $shown),
            )),
            max(0, count($violations) - $shown),
        ];
    }
}
