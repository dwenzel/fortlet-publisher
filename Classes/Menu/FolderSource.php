<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Menu;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * The visible subpages of a folder whose id the property `folder` computes:
 *
 * ```yaml
 * footer: { as: folder, folder: { as: siteSetting, setting: footer.folder }, whenEmpty: inherit }
 * ```
 *
 * A page for which the property computes no value carries no list. A folder without entries
 * gives an empty list (`whenEmpty: empty`, the default) or no list (`whenEmpty: inherit`), so
 * that the list of a page above applies.
 */
final readonly class FolderSource implements MenuListSource
{
    private const WHEN_EMPTY = ['empty', 'inherit'];

    public function __construct(
        private MenuEntries $entries,
    ) {}

    public function name(): string
    {
        return 'folder';
    }

    public function configure(MenuListOptions $options): array
    {
        $options->allow(['folder', 'whenEmpty'], $this->name());
        $folder = null;
        if (array_key_exists('folder', $options->values)) {
            $folder = $options->property($options->values['folder'], $options->location . '.folder');
        } else {
            $options->problem($options->location, 'the option "folder" computes the id of the folder');
        }
        $whenEmpty = $options->values['whenEmpty'] ?? 'empty';
        if (!in_array($whenEmpty, self::WHEN_EMPTY, true)) {
            $options->problem($options->location . '.whenEmpty', 'empty or inherit is expected');
            $whenEmpty = 'empty';
        }

        return [
            'folder' => $folder,
            'whenEmpty' => $whenEmpty,
        ];
    }

    public function list(MenuListContext $context, array $options): ?array
    {
        $folder = $options['folder'] ?? null;
        if (!$folder instanceof PropertyMapping) {
            return null;
        }
        $value = $context->value($folder);
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        $entries = $this->entries->ofFolder((int)$value, $context->idNamespace, $context->languages);
        if ($entries === [] && ($options['whenEmpty'] ?? 'empty') === 'inherit') {
            return null;
        }

        return $entries;
    }
}
