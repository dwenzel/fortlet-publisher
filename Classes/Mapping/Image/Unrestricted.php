<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Image;

use TYPO3\CMS\Core\Resource\ResourceStorage;

/**
 * Runs file operations without the file permissions of the backend user, which TYPO3
 * applies to storages in backend requests: the published data must not depend on who
 * publishes, just as the frontend reads files without such permissions.
 */
final class Unrestricted
{
    /**
     * @template T
     * @param \Closure(): T $operation
     * @return T
     */
    public static function run(ResourceStorage $storage, \Closure $operation): mixed
    {
        $evaluated = $storage->getEvaluatePermissions();
        $storage->setEvaluatePermissions(false);
        try {
            return $operation();
        } finally {
            $storage->setEvaluatePermissions($evaluated);
        }
    }
}
