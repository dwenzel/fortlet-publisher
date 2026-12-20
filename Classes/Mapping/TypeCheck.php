<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Client\TypeList;

/**
 * Compares the types and slots a page document uses with those a target defines.
 */
final class TypeCheck
{
    /**
     * Each problem once, as [kind, name, holder type]: kind is "pageType",
     * "itemType" or "slot"; the holder type is set for slots only.
     *
     * @param array<string, mixed> $document
     * @return list<array{string, string, ?string}>
     */
    public function problems(array $document, TypeList $types): array
    {
        $type = $document['type'] ?? null;
        if (!is_string($type)) {
            return [];
        }
        $problems = [];
        if (!$types->has('page', $type)) {
            $problems[] = ['pageType', $type, null];
        } else {
            $this->slots('page', $type, $document, $types, $problems);
        }
        $this->items($document, $types, $problems);

        return array_values(array_unique($problems, SORT_REGULAR));
    }

    /**
     * @param array<string, mixed> $holder
     * @param list<array{string, string, ?string}> $problems
     */
    private function slots(string $kind, string $type, array $holder, TypeList $types, array &$problems): void
    {
        foreach (array_keys(is_array($holder['slots'] ?? null) ? $holder['slots'] : []) as $slot) {
            if (!$types->hasSlot($kind, $type, (string)$slot)) {
                $problems[] = ['slot', (string)$slot, $type];
            }
        }
    }

    /**
     * @param array<array-key, mixed> $holder
     * @param list<array{string, string, ?string}> $problems
     */
    private function items(array $holder, TypeList $types, array &$problems): void
    {
        foreach (is_array($holder['slots'] ?? null) ? $holder['slots'] : [] as $entries) {
            foreach (is_array($entries) ? $entries : [] as $item) {
                $type = is_array($item) ? ($item['type'] ?? null) : null;
                if (!is_array($item) || !is_string($type)) {
                    continue;
                }
                if (!$types->has('item', $type)) {
                    $problems[] = ['itemType', $type, null];
                } else {
                    /** @var array<string, mixed> $item */
                    $this->slots('item', $type, $item, $types, $problems);
                }
                $this->items($item, $types, $problems);
            }
        }
    }
}
