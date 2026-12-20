<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Status;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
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
     * "published", "edited since publication", "last attempt failed (rejected)", ...
     */
    public function state(LanguageService $language, TargetState $state, ?PageTargetState $detail = null): string
    {
        $text = $language->sL(self::LANGUAGE_FILE . ':state.' . $state->value);

        return $state === TargetState::Failed
            ? sprintf($text, $detail?->publication->failureKind->value ?? '')
            : $text;
    }

    public function targetLabel(PageTargetState $state): string
    {
        $publication = $state->publication;

        return $this->targetRegistry->forSiteIdentifier($publication->site)->get($publication->target)->label
            ?? $publication->target;
    }
}
