<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Form;

use Dwenzel\FortletPublisher\Status\StateLabels;
use Dwenzel\FortletPublisher\Usage\UsageNotices;
use TYPO3\CMS\Backend\Form\FormDataProviderInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * Adds a message above the edit form of a record of a mapped table that names the published
 * pages that use it, per target the editor may publish to. Inline child records get none.
 */
final readonly class UsageNoticeProvider implements FormDataProviderInterface
{
    public function __construct(
        private UsageNotices $notices,
        private LanguageServiceFactory $languageServiceFactory,
        private FlashMessageService $flashMessageService,
    ) {}

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    public function addData(array $result): array
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        $table = $result['tableName'] ?? null;
        $uid = $result['vanillaUid'] ?? null;
        if (!$user instanceof BackendUserAuthentication || ($result['command'] ?? null) !== 'edit'
            || ($result['isInlineChild'] ?? false) === true || !is_string($table) || $table === 'pages' || !is_int($uid) || $uid <= 0) {
            return $result;
        }
        $language = $this->languageServiceFactory->createFromUserPreferences($user);
        $notice = $this->notices->editFormNotice($table, $uid, $user, $language);
        if ($notice !== null) {
            $this->flashMessageService->getMessageQueueByIdentifier()->enqueue(new FlashMessage(
                $notice,
                $language->sL(StateLabels::LANGUAGE_FILE . ':usage.notice.title'),
                ContextualFeedbackSeverity::INFO,
            ));
        }

        return $result;
    }
}
