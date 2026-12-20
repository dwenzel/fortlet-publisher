<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Identity;

/**
 * Derives the Fortlet id of a TYPO3 record: the UUID version 5 (RFC 9562)
 * of the site's id namespace and the name "<table>:<live uid>".
 *
 * Nothing is stored: the same record gives the same id every time and on
 * every target of the site.
 */
final class FortletIdGenerator
{
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /**
     * Id of a record row. A workspace version (t3ver_oid > 0) gets the id
     * of its live record; every other row, translations included, the id
     * of its own uid.
     *
     * @param array<string, mixed> $record
     */
    public function forRecord(string $namespace, string $table, array $record): string
    {
        $versionOf = $record['t3ver_oid'] ?? 0;
        $uid = is_numeric($versionOf) && (int)$versionOf > 0 ? (int)$versionOf : $record['uid'] ?? null;
        if (!is_numeric($uid) || (int)$uid <= 0) {
            throw new \InvalidArgumentException(sprintf('A record of table "%s" without uid has no Fortlet id', $table), 1797762001);
        }

        return $this->forUid($namespace, $table, (int)$uid);
    }

    public function forUid(string $namespace, string $table, int $uid): string
    {
        if ($table === '' || $uid <= 0) {
            throw new \InvalidArgumentException('Table and a positive uid are required', 1797762002);
        }

        return $this->uuid5($namespace, $table . ':' . $uid);
    }

    /**
     * UUID version 5 as defined in RFC 9562, section 5.5.
     */
    public function uuid5(string $namespace, string $name): string
    {
        if (preg_match(self::UUID_PATTERN, $namespace) !== 1) {
            throw new \InvalidArgumentException('The namespace is not a valid UUID', 1797762003);
        }

        $namespaceBytes = (string)hex2bin(str_replace('-', '', $namespace));
        $hash = sha1($namespaceBytes . $name);

        $timeHigh = (hexdec(substr($hash, 12, 4)) & 0x0fff) | 0x5000;
        $clockSequence = (hexdec(substr($hash, 16, 4)) & 0x3fff) | 0x8000;

        return sprintf(
            '%s-%s-%04x-%04x-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            $timeHigh,
            $clockSequence,
            substr($hash, 20, 12),
        );
    }
}
