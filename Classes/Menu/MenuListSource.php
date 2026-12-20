<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Menu;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Computes a menu list for a page, such as the pages of a footer folder. Sources are found
 * by their name, which the mapping file uses as `as` under `pages.navigation.menus`. An
 * installation adds a source by implementing this interface in a service with
 * autoconfiguration; names must be unique.
 */
#[AutoconfigureTag(self::TAG)]
interface MenuListSource
{
    public const TAG = 'fortlet.menu-list-source';

    public function name(): string;

    /**
     * Reads and checks the options of a list; problems go to the reader with their location.
     *
     * @return array<string, mixed> the options as list() receives them
     */
    public function configure(MenuListOptions $options): array;

    /**
     * The entries of the list for a page, or null if the page carries no list of this name.
     * An entry is `['page' => id, 'title' => ?, 'values' => ?]` or `['url' => address,
     * 'title' => text, 'values' => ?]`.
     *
     * @param array<string, mixed> $options as configure() returned them
     * @return list<array<string, mixed>>|null
     */
    public function list(MenuListContext $context, array $options): ?array;
}
