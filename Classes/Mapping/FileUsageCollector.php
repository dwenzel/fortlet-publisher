<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

/**
 * Collects the files and file reference fields used while data is mapped. Converters report
 * what they use; whoever maps a page collects it. Collections can be nested: what is reported
 * belongs to every open collection. Outside a collection, reports are ignored.
 */
final class FileUsageCollector
{
    /** @var list<array{files: array<int, true>, fields: array<string, array{string, int, string}>}> */
    private array $open = [];

    /**
     * @template T
     * @param \Closure(): T $operation
     * @return array{T, FileUsage}
     */
    public function collect(\Closure $operation): array
    {
        $this->open[] = ['files' => [], 'fields' => []];
        $level = array_key_last($this->open);
        try {
            $result = $operation();
            $collected = $this->open[$level];
        } finally {
            array_splice($this->open, $level);
        }
        $files = array_keys($collected['files']);
        sort($files);
        ksort($collected['fields']);

        return [$result, new FileUsage($files, array_values($collected['fields']))];
    }

    public function file(int $uid): void
    {
        if ($uid <= 0) {
            return;
        }
        foreach (array_keys($this->open) as $level) {
            $this->open[$level]['files'][$uid] = true;
        }
    }

    public function field(string $table, int $uid, string $field): void
    {
        if ($uid <= 0) {
            return;
        }
        foreach (array_keys($this->open) as $level) {
            $this->open[$level]['fields'][$table . ':' . $uid . ':' . $field] = [$table, $uid, $field];
        }
    }
}
