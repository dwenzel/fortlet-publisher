<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Permission;

use Dwenzel\FortletPublisher\Configuration\Target;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;

/**
 * Decides whether a backend user may publish to a target.
 *
 * Admins may publish to every target. Other users need the custom
 * permission option "tx_fortletpublisher:<target identifier>" from one of
 * their groups. The option applies to every site with a target of that
 * identifier.
 */
final class PublishPermission
{
    public const CATEGORY = 'tx_fortletpublisher';

    public function mayPublish(BackendUserAuthentication $user, Target|string $target): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        $identifier = $target instanceof Target ? $target->identifier : $target;

        return (bool)$user->check('custom_options', self::optionKey($identifier));
    }

    public static function optionKey(string $identifier): string
    {
        return self::CATEGORY . ':' . $identifier;
    }
}
