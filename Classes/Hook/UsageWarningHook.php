<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Hook;

use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Status\StateLabels;
use Dwenzel\FortletPublisher\Usage\UsageNotices;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * Warns the editor after hiding or deleting a record of a mapped table that published pages
 * use: it names them per target and says that the item will be removed at the next scheduled
 * run. The usage of a deleted record is read before it is deleted.
 */
final class UsageWarningHook
{
    /** @var array<string, string> warnings for records about to be deleted, by "table:uid" */
    private array $beforeDelete = [];

    public function __construct(
        private readonly UsageNotices $notices,
        private readonly LanguageServiceFactory $languageServiceFactory,
        private readonly FlashMessageService $flashMessageService,
    ) {}

    /**
     * @param array<string, mixed> $fieldArray
     */
    public function processDatamap_afterDatabaseOperations(string $status, string $table, int|string $id, array $fieldArray, DataHandler $dataHandler): void
    {
        $enableColumns = Tca::ctrl($table)['enablecolumns'] ?? null;
        $disabled = is_array($enableColumns) ? ($enableColumns['disabled'] ?? null) : null;
        if ($status !== 'update' || $table === 'pages' || !is_string($disabled) || !(is_int($id) || ctype_digit($id))
            || Tca::int($fieldArray[$disabled] ?? 0) === 0) {
            return;
        }
        $this->warn($this->warning($table, (int)$id, $dataHandler));
    }

    public function processCmdmap_preProcess(string $command, string $table, int|string $id, mixed $value, DataHandler $dataHandler): void
    {
        if ($command !== 'delete' || $table === 'pages' || !(is_int($id) || ctype_digit($id))) {
            return;
        }
        $warning = $this->warning($table, (int)$id, $dataHandler);
        if ($warning !== null) {
            $this->beforeDelete[$table . ':' . $id] = $warning;
        }
    }

    public function processCmdmap_postProcess(string $command, string $table, int|string $id, mixed $value, DataHandler $dataHandler): void
    {
        $key = $table . ':' . $id;
        if ($command !== 'delete' || !isset($this->beforeDelete[$key])) {
            return;
        }
        $warning = $this->beforeDelete[$key];
        unset($this->beforeDelete[$key]);
        // only if the record was deleted indeed
        $record = BackendUtility::getRecord($table, (int)$id, '*', '', false);
        $deleted = Tca::ctrlField($table, 'delete');
        if (!is_array($record) || ($deleted !== null && Tca::int($record[$deleted] ?? 0) === 1)) {
            $this->warn($warning);
        }
    }

    private function warning(string $table, int $uid, DataHandler $dataHandler): ?string
    {
        if (!Tca::exists($table)) {
            return null;
        }
        $record = BackendUtility::getRecord($table, $uid, '*', '', false);
        if (!is_array($record)) {
            return null;
        }
        $title = BackendUtility::getRecordTitle($table, $record);
        $language = $this->language($dataHandler);
        $warning = $this->notices->removalWarning($table, $uid, $title !== '' ? $title : $table . ':' . $uid, $language);

        return $warning === null ? null : $language->sL(StateLabels::LANGUAGE_FILE . ':usage.warning.title') . "\n" . $warning;
    }

    private function warn(?string $warning): void
    {
        if ($warning === null) {
            return;
        }
        [$title, $message] = explode("\n", $warning, 2);
        $this->flashMessageService->getMessageQueueByIdentifier()->enqueue(
            new FlashMessage($message, $title, ContextualFeedbackSeverity::WARNING, true),
        );
    }

    private function language(DataHandler $dataHandler): LanguageService
    {
        return $this->languageServiceFactory->createFromUserPreferences($dataHandler->BE_USER);
    }
}
