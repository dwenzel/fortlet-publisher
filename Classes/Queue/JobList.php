<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Queue;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * The jobs a user sees, with their progress and failures, as plain values for the toolbar
 * and its refresh: the user's own jobs, all jobs for admins; unfinished, or finished within
 * the last 24 hours.
 */
final readonly class JobList
{
    public const LANGUAGE_FILE = 'LLL:EXT:fortlet_publisher/Resources/Private/Language/locallang.xlf';
    public const RECENT = 86400;
    public const SHOWN_FAILURES = 20;

    public function __construct(
        private QueueRepository $queue,
        private TargetRegistry $targetRegistry,
        private Context $context,
    ) {}

    /**
     * @return list<array{uid: int, title: string, depth: string, progress: string, details: list<string>, state: string, pending: bool, cancellable: bool, failures: list<array{page: string, reason: string}>, moreFailures: string}>
     */
    public function forUser(BackendUserAuthentication $user, LanguageService $language): array
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');
        $now = $now instanceof \DateTimeImmutable ? $now : new \DateTimeImmutable();
        $userUid = is_array($user->user) && is_numeric($user->user['uid'] ?? null) ? (int)$user->user['uid'] : 0;
        $jobs = $this->queue->jobs($user->isAdmin() ? null : $userUid, $now->modify('-' . self::RECENT . ' seconds'));

        $list = [];
        foreach ($jobs as $job) {
            $target = $this->targetRegistry->forSiteIdentifier($job->site)->get($job->target)->label ?? $job->target;
            $sent = $job->count(EntryState::Sent);
            $details = [];
            if ($job->count(EntryState::Failed) > 0) {
                $details[] = $this->label($language, 'queue.failedCount', [$job->count(EntryState::Failed)]);
            }
            if ($job->count(EntryState::Cancelled) > 0) {
                $details[] = $this->label($language, 'queue.cancelledCount', [$job->count(EntryState::Cancelled)]);
            }
            $failures = $job->count(EntryState::Failed) > 0 ? $this->queue->failures($job->uid) : [];
            $list[] = [
                'uid' => $job->uid,
                'title' => $job->records
                    ? $this->label($language, 'queue.job.records.' . $job->action->value, [$job->total, self::title($job->page), $target])
                    : ($job->selection
                    ? $this->label($language, 'queue.job.chosen.' . $job->action->value, [$job->total, self::title($job->page), $target])
                    : $this->label($language, 'queue.job.' . $job->action->value, [self::title($job->page), $target])),
                'depth' => match (true) {
                    $job->records => $this->label($language, 'queue.depth.records'),
                    $job->selection => $this->label($language, 'queue.depth.chosen'),
                    $job->depth === 0 => $this->label($language, 'queue.depth.all'),
                    default => $this->label($language, 'queue.depth.levels', [$job->depth]),
                },
                'progress' => $this->label($language, 'queue.progress', [$sent, $job->total]),
                'details' => $details,
                'state' => $this->label($language, 'queue.state.' . match (true) {
                    $job->cancelledAt !== null => 'cancelled',
                    $job->isFinished() => 'finished',
                    default => 'waiting',
                }),
                'pending' => !$job->isFinished(),
                'cancellable' => !$job->isFinished() && ($user->isAdmin() || $job->user === $userUid),
                'failures' => array_map(
                    static fn(JobEntry $entry): array => [
                        'page' => $entry->isRecord() ? self::recordTitle($entry->sourceTable, $entry->sourceUid) : self::title($entry->page),
                        'reason' => $entry->reason,
                    ],
                    array_slice($failures, 0, self::SHOWN_FAILURES),
                ),
                'moreFailures' => count($failures) > self::SHOWN_FAILURES
                    ? $this->label($language, 'queue.moreFailures', [count($failures) - self::SHOWN_FAILURES])
                    : '',
            ];
        }

        return $list;
    }

    private static function title(int $pageUid): string
    {
        $page = BackendUtility::getRecord('pages', $pageUid, 'title', '', false);

        return is_array($page) && is_scalar($page['title'] ?? null) ? (string)$page['title'] : '#' . $pageUid;
    }

    private static function recordTitle(string $table, int $uid): string
    {
        $record = BackendUtility::getRecord($table, $uid, '*', '', false);
        $title = is_array($record) ? BackendUtility::getRecordTitle($table, $record) : '';

        return $title !== '' ? $title : $table . ':' . $uid;
    }

    /**
     * @param list<int|string> $arguments
     */
    private function label(LanguageService $language, string $key, array $arguments = []): string
    {
        $text = $language->sL(self::LANGUAGE_FILE . ':' . $key);

        return $arguments === [] ? $text : vsprintf($text, $arguments);
    }
}
