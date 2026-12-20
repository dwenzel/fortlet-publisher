<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Client;

/**
 * One publication or removal of a page or an independent item in a batch request.
 */
final readonly class BatchEntry
{
    public const PUBLISH = 'publish';
    public const REMOVE = 'remove';
    public const PAGE = 'page';
    public const ITEM = 'item';

    /**
     * @param self::PUBLISH|self::REMOVE $action
     * @param self::PAGE|self::ITEM $kind
     * @param array<string, mixed>|\stdClass|\JsonSerializable|null $data the page or item to publish; null to remove
     */
    private function __construct(
        public string $action,
        public string $kind,
        public string $id,
        public array|\stdClass|\JsonSerializable|null $data,
    ) {}

    /**
     * @param array<string, mixed>|\stdClass|\JsonSerializable $page
     */
    public static function publishPage(string $id, array|\stdClass|\JsonSerializable $page): self
    {
        return new self(self::PUBLISH, self::PAGE, $id, $page);
    }

    /**
     * @param array<string, mixed>|\stdClass|\JsonSerializable $item
     */
    public static function publishItem(string $id, array|\stdClass|\JsonSerializable $item): self
    {
        return new self(self::PUBLISH, self::ITEM, $id, $item);
    }

    public static function removePage(string $id): self
    {
        return new self(self::REMOVE, self::PAGE, $id, null);
    }

    public static function removeItem(string $id): self
    {
        return new self(self::REMOVE, self::ITEM, $id, null);
    }

    public function isRemoval(): bool
    {
        return $this->action === self::REMOVE;
    }

    /**
     * The entry as the batch endpoint takes it: the page or item to publish, the id to remove.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['action' => $this->action, $this->kind => $this->data ?? $this->id];
    }
}
