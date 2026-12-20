<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Menu;

use Dwenzel\FortletPublisher\Menu\FolderSource;
use Dwenzel\FortletPublisher\Menu\MenuEntries;
use Dwenzel\FortletPublisher\Menu\MenuListSourceRegistry;
use Dwenzel\FortletPublisher\Menu\MenuLists;
use Dwenzel\FortletPublisher\Menu\PagesSource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MenuListsTest extends TestCase
{
    #[Test]
    public function registryFindsSourcesByName(): void
    {
        $entries = (new \ReflectionClass(MenuEntries::class))->newInstanceWithoutConstructor();
        $folder = new FolderSource($entries);
        $registry = new MenuListSourceRegistry([new PagesSource($entries), $folder]);

        self::assertSame($folder, $registry->get('folder'));
        self::assertSame(['folder', 'pages'], $registry->names());
        self::assertFalse($registry->has('tree'));
    }

    #[Test]
    public function entriesAreChecked(): void
    {
        self::assertNull(MenuLists::problem(['page' => 'a1']));
        self::assertNull(MenuLists::problem(['page' => 'a1', 'title' => 'Press', 'values' => ['isSignLanguage' => true]]));
        self::assertNull(MenuLists::problem(['url' => 'https://example.org', 'title' => 'Partner']));
        self::assertSame('it needs either a page or an address', MenuLists::problem(['title' => 'Press']));
        self::assertSame('it needs either a page or an address', MenuLists::problem(['page' => 'a1', 'url' => 'https://example.org', 'title' => 'x']));
        self::assertSame('a link needs a title', MenuLists::problem(['url' => 'https://example.org']));
        self::assertSame('its title is not text', MenuLists::problem(['page' => 'a1', 'title' => ' ']));
        self::assertSame('its values are not a map', MenuLists::problem(['page' => 'a1', 'values' => [true]]));
        self::assertSame('the value "current" has a name the target uses itself', MenuLists::problem(['page' => 'a1', 'values' => ['current' => true]]));
        self::assertSame('it has the unknown key "uid"', MenuLists::problem(['page' => 'a1', 'uid' => 3]));
    }
}
