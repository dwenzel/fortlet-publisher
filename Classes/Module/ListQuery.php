<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Module;

use Dwenzel\FortletPublisher\Queue\Subtree;

/**
 * What the publishing module lists: the page, the depth, the language, an optional filter by
 * one target and states, and the page of rows.
 */
final readonly class ListQuery
{
    public const ROWS = 100;

    /**
     * @param int $page the page selected in the page tree, in the default language
     * @param int $depth levels below the page; 0 for all levels
     * @param list<ListState> $states the filter; empty for none
     * @param int $rowsPage the page of rows, from 1
     */
    public function __construct(
        public int $page,
        public int $depth = 1,
        public int $language = 0,
        public string $target = '',
        public array $states = [],
        public int $rowsPage = 1,
    ) {}

    /**
     * From request parameters; values out of range fall back to the defaults.
     *
     * @param array<array-key, mixed> $parameters
     */
    public static function fromParameters(int $page, array $parameters): self
    {
        $depth = filter_var($parameters['depth'] ?? null, FILTER_VALIDATE_INT);
        $language = filter_var($parameters['language'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $rowsPage = filter_var($parameters['rowsPage'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $states = $parameters['states'] ?? [];
        $states = is_array($states) ? $states : explode(',', is_string($states) ? $states : '');
        $target = $parameters['target'] ?? '';

        return new self(
            $page,
            is_int($depth) && in_array($depth, Subtree::DEPTHS, true) ? $depth : 1,
            is_int($language) ? $language : 0,
            is_string($target) ? $target : '',
            ListState::fromValues(array_values(array_filter($states, 'is_string'))),
            is_int($rowsPage) ? $rowsPage : 1,
        );
    }

    /**
     * Whether the states narrow the list: none chosen or all chosen show every page.
     */
    public function isFiltered(): bool
    {
        return $this->target !== '' && $this->states !== [] && count($this->states) < count(ListState::cases());
    }

    /**
     * @return list<string>
     */
    public function stateValues(): array
    {
        return array_map(static fn(ListState $state): string => $state->value, $this->states);
    }
}
