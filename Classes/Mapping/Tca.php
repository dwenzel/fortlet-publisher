<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

/**
 * Typed reads from TCA.
 */
final class Tca
{
    /**
     * @return array<array-key, mixed>
     */
    public static function ctrl(string $table): array
    {
        $ctrl = self::table($table)['ctrl'] ?? null;

        return is_array($ctrl) ? $ctrl : [];
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public static function fieldConfiguration(string $table, string $field): ?array
    {
        $columns = self::table($table)['columns'] ?? null;
        $column = is_array($columns) ? ($columns[$field] ?? null) : null;
        $config = is_array($column) ? ($column['config'] ?? null) : null;

        return is_array($config) ? $config : null;
    }

    /**
     * The column definitions of a table, by field name.
     *
     * @return array<string, array<array-key, mixed>>
     */
    public static function columns(string $table): array
    {
        $columns = self::table($table)['columns'] ?? null;
        $result = [];
        foreach (is_array($columns) ? $columns : [] as $field => $column) {
            if (is_string($field) && is_array($column)) {
                $result[$field] = $column;
            }
        }

        return $result;
    }

    /**
     * A translation with the values of its default record in the fields TYPO3 does not
     * translate (`l10n_mode: exclude`).
     *
     * @param array<string, mixed> $translation
     * @param array<string, mixed> $default
     * @return array<string, mixed>
     */
    public static function withExcludedFields(string $table, array $translation, array $default): array
    {
        foreach (self::columns($table) as $field => $column) {
            if (($column['l10n_mode'] ?? null) === 'exclude' && array_key_exists($field, $default)) {
                $translation[$field] = $default[$field];
            }
        }

        return $translation;
    }

    public static function ctrlField(string $table, string $key): ?string
    {
        $value = self::ctrl($table)[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function exists(string $table): bool
    {
        return self::table($table) !== [];
    }

    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int)$value : 0;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function table(string $table): array
    {
        $tca = $GLOBALS['TCA'] ?? null;
        $definition = is_array($tca) ? ($tca[$table] ?? null) : null;

        return is_array($definition) ? $definition : [];
    }
}
