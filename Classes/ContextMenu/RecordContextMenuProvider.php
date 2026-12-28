<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\ContextMenu;

use Dwenzel\FortletPublisher\Backend\RecordPublishButtons;
use Dwenzel\FortletPublisher\Configuration\Target;
use TYPO3\CMS\Backend\ContextMenu\ItemProviders\AbstractProvider;

/**
 * Adds a "Fortlet" submenu to the context menu of a record whose table the mapping file of
 * the record's site maps to independent items, with "Publish to <target>" and "Remove from
 * <target>" for every usable target the user may publish to. A record whose entry follows its
 * pages gets only "Update on <target>", for the targets that hold its item and where it was
 * edited since, and no submenu when there is none.
 */
final class RecordContextMenuProvider extends AbstractProvider
{
    private const LANGUAGE_FILE = 'LLL:EXT:fortlet_publisher/Resources/Private/Language/locallang.xlf';
    private const PUBLISH = 'fortletPublishRecord_';
    private const REMOVE = 'fortletRemoveRecord_';
    private const UPDATE = 'fortletUpdateRecord_';

    /** @var list<Target>|null */
    private ?array $targets = null;

    private ?bool $followsPages = null;

    public function __construct(
        private readonly RecordPublishButtons $records,
    ) {
        parent::__construct();
    }

    public function getPriority(): int
    {
        return 45;
    }

    public function canHandle(): bool
    {
        return $this->table !== 'pages' && $this->permittedTargets() !== [];
    }

    /**
     * @param array<string, mixed> $items
     * @return array<string, mixed>
     */
    public function addItems(array $items): array
    {
        $this->initDisabledItems();
        $children = [];
        if ($this->followsPages()) {
            foreach ($this->permittedTargets() as $target) {
                $children[self::UPDATE . $target->identifier] = [
                    'label' => $this->label('contextMenu.update', $target->label),
                    'iconIdentifier' => 'actions-cloud-upload',
                    'callbackAction' => 'publishRecord',
                ];
            }
        }
        foreach ($this->followsPages() ? [] : $this->permittedTargets() as $target) {
            $children[self::PUBLISH . $target->identifier] = [
                'label' => $this->label('contextMenu.publish', $target->label),
                'iconIdentifier' => 'actions-cloud-upload',
                'callbackAction' => 'publishRecord',
            ];
            $children[self::REMOVE . $target->identifier] = [
                'label' => $this->label('contextMenu.remove', $target->label),
                'iconIdentifier' => 'actions-cloud-slash',
                'callbackAction' => 'removeRecord',
            ];
        }

        return $items + $this->prepareItems([
            'fortletDivider' => ['type' => 'divider'],
            'fortlet' => [
                'type' => 'submenu',
                'label' => self::LANGUAGE_FILE . ':contextMenu.submenu',
                'iconIdentifier' => 'actions-cloud-upload',
                'callbackAction' => 'openSubmenu',
                'childItems' => $children,
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function getAdditionalAttributes(string $itemName): array
    {
        foreach ([self::PUBLISH => 'publish', self::REMOVE => 'remove', self::UPDATE => 'update'] as $prefix => $action) {
            if (str_starts_with($itemName, $prefix)) {
                return [
                    'data-callback-module' => PageContextMenuProvider::MODULE,
                    'data-target' => substr($itemName, strlen($prefix)),
                    'data-action' => $action,
                ];
            }
        }

        return [];
    }

    protected function canRender(string $itemName, string $type): bool
    {
        return !in_array($itemName, $this->disabledItems, true);
    }

    /**
     * @return list<Target>
     */
    private function permittedTargets(): array
    {
        if ($this->targets !== null) {
            return $this->targets;
        }
        $uid = (int)$this->identifier;
        $this->targets = $uid > 0 && $this->table !== '' ? $this->records->permittedTargets($this->table, $uid, $this->backendUser) : [];
        if ($this->targets !== [] && $this->followsPages()) {
            $this->targets = $this->records->updatableTargets($this->table, $uid, $this->targets);
        }

        return $this->targets;
    }

    private function followsPages(): bool
    {
        return $this->followsPages ??= $this->records->followsPages($this->table, (int)$this->identifier);
    }

    private function label(string $key, string $target): string
    {
        return sprintf($this->languageService->sL(self::LANGUAGE_FILE . ':' . $key), $target);
    }
}
