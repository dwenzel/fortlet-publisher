<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Menu;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * A list of named pages, each with values for the template:
 *
 * ```yaml
 * accessibility:
 *   as: pages
 *   entries:
 *     - { page: { as: siteSetting, setting: accessibility.signLanguage }, values: { isSignLanguage: true } }
 *     - { page: { as: siteSetting, setting: accessibility.plainLanguage }, values: { isPlainLanguage: true } }
 * ```
 *
 * A page for which no entry computes a page id carries no list; pages that are left out of
 * menus (hidden, for example) are not entries, so the list may be empty.
 */
final readonly class PagesSource implements MenuListSource
{
    /** Names the target gives the values of an entry itself */
    public const RESERVED = ['title', 'path', 'active', 'current', 'external'];

    public function __construct(
        private MenuEntries $entries,
    ) {}

    public function name(): string
    {
        return 'pages';
    }

    public function configure(MenuListOptions $options): array
    {
        $options->allow(['entries'], $this->name());
        $entries = $options->values['entries'] ?? null;
        if (!is_array($entries) || $entries === [] || !array_is_list($entries)) {
            $options->problem($options->location . '.entries', 'a list of entries with a "page" is expected');

            return ['entries' => []];
        }
        $configured = [];
        foreach ($entries as $index => $entry) {
            $location = $options->location . '.entries.' . $index;
            if (!is_array($entry) || !array_key_exists('page', $entry)) {
                $options->problem($location, 'an entry with a "page" is expected');
                continue;
            }
            foreach (array_keys($entry) as $key) {
                if (!in_array($key, ['page', 'values'], true)) {
                    $options->problem($location . '.' . $key, 'unknown key; allowed: page, values');
                }
            }
            $values = $entry['values'] ?? [];
            if (!is_array($values) || ($values !== [] && array_is_list($values))) {
                $options->problem($location . '.values', 'a map of names and values is expected');
                $values = [];
            }
            foreach (array_keys($values) as $name) {
                if (in_array((string)$name, self::RESERVED, true)) {
                    $options->problem($location . '.values.' . $name, sprintf('the target uses this name itself; reserved: %s', implode(', ', self::RESERVED)));
                }
            }
            $configured[] = ['page' => $options->property($entry['page'], $location . '.page'), 'values' => $values];
        }

        return ['entries' => $configured];
    }

    public function list(MenuListContext $context, array $options): ?array
    {
        $computed = false;
        $list = [];
        foreach (is_array($options['entries'] ?? null) ? $options['entries'] : [] as $entry) {
            if (!is_array($entry) || !($entry['page'] ?? null) instanceof PropertyMapping) {
                continue;
            }
            $page = $entry['page'];
            $value = $context->value($page);
            if ($value === null || $value === '' || !is_numeric($value)) {
                continue;
            }
            $computed = true;
            $item = $this->entries->ofPage((int)$value, $context->idNamespace, $context->languages);
            if ($item === null) {
                continue;
            }
            $values = is_array($entry['values'] ?? null) ? $entry['values'] : [];
            $list[] = $values === [] ? $item : [...$item, 'values' => $values];
        }

        return $computed ? $list : null;
    }
}
