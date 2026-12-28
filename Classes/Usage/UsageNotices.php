<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Usage;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\ItemMapper;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Status\StateLabels;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * The texts that tell editors which published pages use a record of a mapped table: in its
 * edit form, and as a warning when it is hidden or deleted. Up to five pages are named per
 * target.
 */
final readonly class UsageNotices
{
    public const NAMED = 5;

    public function __construct(
        private ItemMapper $itemMapper,
        private TargetRegistry $targetRegistry,
        private PublishPermission $permission,
        private RecordUsage $usage,
    ) {}

    /**
     * The targets of the record's site with the published pages there that use it; only
     * targets with such pages. With a user, only the targets the user may publish to.
     *
     * @return list<array{Target, list<UsagePage>}>
     */
    public function publishedUsage(string $table, int $uid, ?BackendUserAuthentication $user = null): array
    {
        try {
            $site = $this->itemMapper->siteOf($table, $uid);
        } catch (NotPublishable) {
            return [];
        }
        if (!$this->itemMapper->maps($site, $table)) {
            return [];
        }
        $targets = array_values(array_filter(
            $this->targetRegistry->forSite($site)->targets,
            fn(Target $target): bool => $user === null || $this->permission->mayPublish($user, $target),
        ));
        if ($targets === []) {
            return [];
        }
        $usage = $this->usage->forRecord($table, $uid);
        $result = [];
        foreach ($targets as $target) {
            $pages = $usage->publishedPages($target->identifier);
            if ($pages !== []) {
                usort($pages, static fn(UsagePage $a, UsagePage $b): int => [$a->title, $a->uid] <=> [$b->title, $b->uid]);
                $result[] = [$target, $pages];
            }
        }

        return $result;
    }

    /**
     * Per target: "Used on 2 published pages on Preview: "Team", "Contact"."; null if no
     * published page the user may publish to uses the record.
     */
    public function editFormNotice(string $table, int $uid, BackendUserAuthentication $user, LanguageService $language): ?string
    {
        $lines = [];
        foreach ($this->publishedUsage($table, $uid, $user) as [$target, $pages]) {
            $lines[] = sprintf($this->label($language, 'usage.notice'), count($pages), $target->label, $this->names($language, $pages));
        }

        return $lines === [] ? null : implode(' ', [...$lines, $this->label($language, 'usage.notice.list')]);
    }

    /**
     * The warning after hiding or deleting the record; null if no published page uses it.
     */
    public function removalWarning(string $table, int $uid, string $title, LanguageService $language): ?string
    {
        $lines = [];
        foreach ($this->publishedUsage($table, $uid) as [$target, $pages]) {
            $lines[] = sprintf($this->label($language, 'usage.warning'), $title, $target->label, $this->names($language, $pages));
        }

        return $lines === [] ? null : implode(' ', $lines);
    }

    /**
     * @param list<UsagePage> $pages
     */
    private function names(LanguageService $language, array $pages): string
    {
        $names = implode(', ', array_map(static fn(UsagePage $page): string => '"' . $page->title . '"', array_slice($pages, 0, self::NAMED)));
        $more = count($pages) - self::NAMED;

        return $more > 0 ? sprintf($this->label($language, 'usage.more'), $names, $more) : $names;
    }

    private function label(LanguageService $language, string $key): string
    {
        return $language->sL(StateLabels::LANGUAGE_FILE . ':' . $key);
    }
}
