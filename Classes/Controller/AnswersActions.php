<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Controller;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\OutcomeKind;
use Dwenzel\FortletPublisher\Client\Violation;
use Dwenzel\FortletPublisher\Configuration\Target;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * JSON answers of the publishing actions: {success, title, message, violations}.
 */
trait AnswersActions
{
    private const LANGUAGE_FILE = 'LLL:EXT:fortlet_publisher/Resources/Private/Language/locallang.xlf';

    /**
     * @param string $note added to the message of a success
     * @param string $failureNote added to the message of a failure
     */
    private function outcome(LanguageService $language, string $action, Outcome $outcome, string $title, Target $target, string $note = '', string $failureNote = ''): ResponseInterface
    {
        if ($outcome->isSuccess()) {
            return $this->answer(
                true,
                $this->label($language, 'action.' . $action . '.success.title'),
                trim($this->label($language, 'action.' . $action . '.success', [$title, $target->label]) . ' ' . $note),
            );
        }
        $reason = match ($outcome->kind) {
            OutcomeKind::Rejected => 'rejected',
            OutcomeKind::NotAuthorised => 'notAuthorised',
            OutcomeKind::Conflict => 'conflict',
            default => $outcome->statusCode === null ? 'unreachable' : 'failed',
        };
        $message = $this->label($language, 'action.' . $action . '.failure', [$title, $target->label])
            . ' ' . $this->label($language, 'outcome.' . $reason, [$target->label]);
        if ($outcome->message !== '' && $reason !== 'unreachable') {
            $message .= ' ' . $outcome->message;
        }
        if ($failureNote !== '') {
            $message .= ' ' . $failureNote;
        }

        return $this->answer(
            false,
            $this->label($language, 'action.' . $action . '.failure.title'),
            $message,
            $outcome->violations,
        );
    }

    /**
     * @param list<string> $arguments
     */
    private function refuse(LanguageService $language, string $reason, int $status, array $arguments = []): ResponseInterface
    {
        return $this->answer(
            false,
            $this->label($language, 'refused.title'),
            $this->label($language, 'refused.' . $reason, $arguments),
            [],
            $status,
        );
    }

    /**
     * @param list<Violation> $violations
     */
    private function answer(bool $success, string $title, string $message, array $violations = [], int $status = 200): ResponseInterface
    {
        return new JsonResponse([
            'success' => $success,
            'title' => $title,
            'message' => $message,
            'violations' => array_map(
                static fn(Violation $violation): array => ['location' => $violation->location, 'message' => $violation->message],
                $violations,
            ),
        ], $status);
    }

    /**
     * @param list<string> $arguments
     */
    private function label(LanguageService $language, string $key, array $arguments = [], bool $local = true): string
    {
        $text = $language->sL($local ? self::LANGUAGE_FILE . ':' . $key : $key);

        return $arguments === [] ? $text : vsprintf($text, $arguments);
    }

    /**
     * @param list<array{string, string, ?string}> $problems
     */
    private function missing(LanguageService $language, array $problems): string
    {
        return implode(', ', array_map(
            fn(array $problem): string => $this->label(
                $language,
                'check.' . $problem[0],
                $problem[2] === null ? [$problem[1]] : [$problem[1], $problem[2]],
            ),
            $problems,
        ));
    }
}
