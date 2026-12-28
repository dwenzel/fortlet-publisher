<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Backend;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\ItemMapper;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Status\PageTargetState;
use Dwenzel\FortletPublisher\Status\RecordStateResolver;
use Dwenzel\FortletPublisher\Status\StateLabels;
use Dwenzel\FortletPublisher\Status\TargetState;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDown\DropDownItem;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDownButton;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Builds the Publish and Unpublish buttons for the header bar of the edit form of a record
 * whose table the mapping file of the record's site maps to independent items. A record whose
 * entry follows its pages (`publish: withPages`) gets only an Update button, for the targets
 * that hold its item and where it was edited since.
 */
final readonly class RecordPublishButtons
{
    public function __construct(
        private TargetRegistry $targetRegistry,
        private PublishPermission $permission,
        private ItemMapper $itemMapper,
        private RecordStateResolver $resolver,
        private StateLabels $labels,
        private IconFactory $iconFactory,
    ) {}

    /**
     * The record of the edit form, or null if the request edits something else than one record
     * of a table other than pages.
     */
    public function editedRecord(ServerRequestInterface $request): ?RecordReference
    {
        $route = $request->getAttribute('route');
        if (!$route instanceof Route || $route->getOption('_identifier') !== 'record_edit') {
            return null;
        }
        $body = $request->getParsedBody();
        $edit = (is_array($body) ? ($body['edit'] ?? null) : null) ?? $request->getQueryParams()['edit'] ?? null;
        if (!is_array($edit) || count($edit) !== 1) {
            return null;
        }
        $table = array_key_first($edit);
        $records = $edit[$table];
        if (!is_string($table) || $table === 'pages' || !is_array($records) || count($records) !== 1) {
            return null;
        }
        $uid = array_key_first($records);
        if (!is_int($uid) || $uid <= 0 || $records[$uid] !== 'edit') {
            return null;
        }

        return new RecordReference($table, $uid);
    }

    /**
     * The targets the user may publish the record's item to; none if the record is outside a
     * site, not live, or of a table the site's mapping file does not map.
     *
     * @return list<Target>
     */
    public function permittedTargets(string $table, int $uid, BackendUserAuthentication $user): array
    {
        try {
            $site = $this->itemMapper->siteOf($table, $uid);
        } catch (NotPublishable) {
            return [];
        }
        if (!$this->itemMapper->maps($site, $table)) {
            return [];
        }

        return array_values(array_filter(
            $this->targetRegistry->forSite($site)->targets,
            fn(Target $target): bool => $this->permission->mayPublish($user, $target),
        ));
    }

    /**
     * Whether the record's item follows the pages that refer to it.
     */
    public function followsPages(string $table, int $uid): bool
    {
        try {
            return $this->itemMapper->followsPages($this->itemMapper->siteOf($table, $uid), $table);
        } catch (NotPublishable) {
            return false;
        }
    }

    /**
     * Of the targets, those that hold the record's item and where it was edited since.
     *
     * @param list<Target> $targets
     * @return list<Target>
     */
    public function updatableTargets(string $table, int $uid, array $targets): array
    {
        $states = $this->states($table, $uid);

        return array_values(array_filter(
            $targets,
            static fn(Target $target): bool => ($states[$target->identifier] ?? null)?->state === TargetState::Edited,
        ));
    }

    /**
     * @return array<string, PageTargetState> by target identifier
     */
    private function states(string $table, int $uid): array
    {
        $states = [];
        foreach ($this->resolver->forRecords($table, [$uid])[$uid] ?? [] as $state) {
            $states[$state->publication->target] = $state;
        }

        return $states;
    }

    /**
     * @return list<DropDownButton>
     */
    public function buttons(string $table, int $uid, BackendUserAuthentication $user, LanguageService $language): array
    {
        $targets = $this->permittedTargets($table, $uid, $user);
        if ($targets === []) {
            return [];
        }
        if ($this->followsPages($table, $uid)) {
            $updatable = $this->updatableTargets($table, $uid, $targets);
            if ($updatable === []) {
                return [];
            }
            $update = $this->button($language, 'update', 'actions-cloud-upload');
            foreach ($updatable as $target) {
                $update->addItem($this->item($language, $table, $uid, $target, 'update', sprintf($language->sL(StateLabels::LANGUAGE_FILE . ':button.record.update.target'), $target->label)));
            }

            return [$update];
        }
        $states = $this->states($table, $uid);

        $publish = $this->button($language, 'publish', 'actions-cloud-upload');
        foreach ($targets as $target) {
            $state = $states[$target->identifier] ?? null;
            $text = $this->labels->state($language, $state->state ?? TargetState::NotPublished, $state);
            $publish->addItem($this->item($language, $table, $uid, $target, 'publish', $target->label . ' (' . $text . ')'));
        }
        $buttons = [$publish];

        $published = array_filter($targets, static fn(Target $target): bool => ($states[$target->identifier] ?? null)?->isOnTarget() ?? false);
        if ($published !== []) {
            $unpublish = $this->button($language, 'unpublish', 'actions-cloud-slash');
            foreach ($published as $target) {
                $unpublish->addItem($this->item($language, $table, $uid, $target, 'remove', $target->label));
            }
            $buttons[] = $unpublish;
        }

        return $buttons;
    }

    private function button(LanguageService $language, string $name, string $icon): DropDownButton
    {
        $button = GeneralUtility::makeInstance(DropDownButton::class);
        $button
            ->setLabel($language->sL(StateLabels::LANGUAGE_FILE . ':button.' . $name))
            ->setTitle($language->sL(StateLabels::LANGUAGE_FILE . ':button.record.' . $name . '.title'))
            ->setIcon($this->iconFactory->getIcon($icon, IconSize::SMALL))
            ->setShowLabelText(true);

        return $button;
    }

    private function item(LanguageService $language, string $table, int $uid, Target $target, string $action, string $label): DropDownItem
    {
        $item = GeneralUtility::makeInstance(DropDownItem::class);
        $item
            ->setTag('button')
            ->setLabel($label)
            ->setAttributes([
                'type' => 'button',
                'data-fortlet-action' => $action,
                'data-fortlet-target' => $target->identifier,
                'data-fortlet-table' => $table,
                'data-fortlet-uid' => (string)$uid,
                'data-fortlet-save-first-title' => $language->sL(StateLabels::LANGUAGE_FILE . ':button.saveFirst.title'),
                'data-fortlet-save-first' => $language->sL(StateLabels::LANGUAGE_FILE . ':button.saveFirst'),
            ]);

        return $item;
    }
}
