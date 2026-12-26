<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Status;

use Dwenzel\FortletPublisher\Client\Violation;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * Texts for page states, shared by the page tree and the header bar buttons.
 */
final readonly class StateLabels
{
    public const LANGUAGE_FILE = 'LLL:EXT:fortlet_publisher/Resources/Private/Language/locallang.xlf';

    public function __construct(
        private TargetRegistry $targetRegistry,
    ) {}

    /**
     * "published", "edited since publication", "last attempt failed (rejected)", ..., followed by
     * "will be published on <time>" for a page waiting for its start time
     */
    public function state(LanguageService $language, TargetState $state, ?PageTargetState $detail = null): string
    {
        $text = $language->sL(self::LANGUAGE_FILE . ':state.' . $state->value);
        $text = $state === TargetState::Failed
            ? sprintf($text, $detail?->publication->failureKind->value ?? '') . $this->failure($language, $detail)
            : $text;
        $waitsUntil = $detail?->publication->waitsUntil;
        if ($waitsUntil !== null) {
            $text .= ', ' . sprintf(
                $language->sL(self::LANGUAGE_FILE . ':state.waiting'),
                BackendUtility::datetime($waitsUntil->getTimestamp()),
            );
        }

        return $text;
    }

    /**
     * ": <message> [<location>: <message>; ...; and 2 more]" for a recorded failure, the target's
     * first three violations in brackets; empty without a message and violations.
     */
    private function failure(LanguageService $language, ?PageTargetState $detail): string
    {
        $publication = $detail?->publication;
        if ($publication === null) {
            return '';
        }
        [$shown, $more] = Violation::summary($publication->failureViolations);
        if ($more > 0) {
            $shown .= '; ' . sprintf($language->sL(self::LANGUAGE_FILE . ':state.failed.more'), $more);
        }
        $text = $publication->failureMessage !== '' ? ': ' . $publication->failureMessage : '';

        return $shown === '' ? $text : $text . ' [' . $shown . ']';
    }

    public function targetLabel(PageTargetState $state): string
    {
        $publication = $state->publication;

        return $this->targetRegistry->forSiteIdentifier($publication->site)->get($publication->target)->label
            ?? $publication->target;
    }
}
