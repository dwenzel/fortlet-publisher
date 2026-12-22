<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Hook;

use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Publication\TranslationPlaces;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\DataHandler;

/**
 * Queues published page translations whose place on the target changes when a page or its
 * translation is saved, created, moved, hidden, deleted or restored: the places are read
 * before and after the change.
 */
final class TranslationPlacesHook
{
    private const COMMANDS = ['move', 'delete', 'undelete', 'localize', 'copyToLanguage'];

    /** @var array<int, array<int, array<int, ?int>>> places before the change, by default page, by DataHandler */
    private array $before = [];

    public function __construct(
        private readonly TranslationPlaces $places,
    ) {}

    /**
     * @param array<string, mixed> $fieldArray
     */
    public function processDatamap_preProcessFieldArray(array $fieldArray, string $table, int|string $id, DataHandler $dataHandler): void
    {
        if ($table !== 'pages') {
            return;
        }
        $defaultUid = is_int($id) || ctype_digit($id)
            ? $this->defaultUid((int)$id)
            : Tca::int($fieldArray['l10n_parent'] ?? null);
        $this->remember($dataHandler, $defaultUid);
    }

    public function processCmdmap_preProcess(string $command, string $table, int|string $id, mixed $value, DataHandler $dataHandler): void
    {
        if ($table === 'pages' && in_array($command, self::COMMANDS, true) && (is_int($id) || ctype_digit($id))) {
            $this->remember($dataHandler, $this->defaultUid((int)$id));
        }
    }

    public function processDatamap_afterAllOperations(DataHandler $dataHandler): void
    {
        $this->queue($dataHandler);
    }

    public function processCmdmap_afterFinish(DataHandler $dataHandler): void
    {
        $this->queue($dataHandler);
    }

    private function remember(DataHandler $dataHandler, int $defaultUid): void
    {
        $key = spl_object_id($dataHandler);
        if ($defaultUid > 0 && !isset($this->before[$key][$defaultUid])) {
            $this->before[$key][$defaultUid] = $this->places->snapshot($defaultUid);
        }
    }

    private function queue(DataHandler $dataHandler): void
    {
        $key = spl_object_id($dataHandler);
        $before = $this->before[$key] ?? [];
        unset($this->before[$key]);
        $user = Tca::int($dataHandler->BE_USER->user['uid'] ?? null);
        foreach ($before as $defaultUid => $places) {
            $this->places->queueMoved($defaultUid, $places, $user);
        }
    }

    private function defaultUid(int $uid): int
    {
        $row = BackendUtility::getRecord('pages', $uid, 'uid,l10n_parent,sys_language_uid', '', false);
        if (!is_array($row)) {
            return 0;
        }
        $parent = Tca::int($row['l10n_parent'] ?? null);

        return Tca::int($row['sys_language_uid'] ?? null) > 0 && $parent > 0 ? $parent : $uid;
    }
}
