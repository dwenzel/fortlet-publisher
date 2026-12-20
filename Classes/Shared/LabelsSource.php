<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Shared;

use Dwenzel\FortletPublisher\Configuration\Target;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Interface labels from translation files. The files are merged in the given order, a
 * later file overriding labels with the same id, and nested by the dotted parts of the
 * ids: `label.menu.open` becomes `{label: {menu: {open: …}}}`. Conflicting ids are
 * resolved as in TYPO3 and reported as warnings.
 *
 * ```yaml
 * shared:
 *   lang: { as: labels, files: ['EXT:site/Resources/Private/Language/locallang.xlf'] }
 * ```
 */
final readonly class LabelsSource implements SharedSource
{
    public function __construct(
        private LabelReader $reader,
    ) {}

    public function name(): string
    {
        return 'labels';
    }

    public function validate(array $options): array
    {
        $problems = [];
        foreach (array_keys($options) as $option) {
            if ($option !== 'files') {
                $problems[] = sprintf('the source "labels" has no option "%s"; options: files', $option);
            }
        }
        $files = $options['files'] ?? null;
        if (!is_array($files) || $files === [] || !array_is_list($files) || array_filter($files, static fn(mixed $file): bool => !is_string($file) || $file === '') !== []) {
            $problems[] = 'the option "files" lists one or more translation files';
        }

        return $problems;
    }

    public function document(Site $site, SiteLanguage $language, array $options, ?Target $target = null): SharedDocument
    {
        $labels = [];
        foreach (is_array($options['files'] ?? null) ? $options['files'] : [] as $file) {
            if (!is_string($file)) {
                continue;
            }
            $path = GeneralUtility::getFileAbsFileName($file);
            if ($path === '' || !is_file($path)) {
                throw new SharedDocumentProblem(sprintf('The translation file "%s" was not found', $file));
            }
            $labels = array_replace($labels, $this->reader->labels($file, $language));
        }
        $warnings = [];

        return new SharedDocument(self::nest($labels, $warnings), $warnings);
    }

    /**
     * Nests labels by the dotted parts of their ids as TYPO3's `ArrayUtility::unflatten()`
     * does: in the order of the labels, a later one replacing what is in its way. A label
     * that is also the start of another id (`menu` and `menu.title`) thus loses to the later
     * of the two; each such conflict is added to the warnings.
     *
     * @param array<array-key, string> $labels by dotted id
     * @param list<string> $warnings
     * @return array<string, mixed>
     */
    public static function nest(array $labels, array &$warnings = []): array
    {
        /** @var array<string, array{string, string}> $conflicts by the losing id: [loser, winner] */
        $conflicts = [];
        $tree = [];
        foreach ($labels as $id => $text) {
            $id = (string)$id;
            $tree = self::place($tree, explode('.', $id), $text, $id, '', $conflicts);
        }
        foreach ($conflicts as [$loser, $winner]) {
            $warnings[] = sprintf(
                'The label "%s" is also the start of the label "%s", or the other way round; "%s" is used, as in TYPO3',
                strlen($loser) < strlen($winner) ? $loser : $winner,
                strlen($loser) < strlen($winner) ? $winner : $loser,
                $winner,
            );
        }

        return self::sorted($tree);
    }

    /**
     * @param array<string, mixed> $tree
     * @param non-empty-list<string> $parts
     * @param array<string, array{string, string}> $conflicts
     * @return array<string, mixed>
     */
    private static function place(array $tree, array $parts, string $text, string $id, string $prefix, array &$conflicts): array
    {
        $key = array_shift($parts);
        if ($parts === []) {
            if (is_array($tree[$key] ?? null)) {
                $loser = self::firstId($tree[$key], $prefix . $key);
                $conflicts[$loser] = [$loser, $id];
            }
            $tree[$key] = $text;

            return $tree;
        }
        $branch = $tree[$key] ?? [];
        if (!is_array($branch)) {
            $loser = $prefix . $key;
            $conflicts[$loser] = [$loser, $id];
            $branch = [];
        }
        /** @var array<string, mixed> $branch */
        $tree[$key] = self::place($branch, $parts, $text, $id, $prefix . $key . '.', $conflicts);

        return $tree;
    }

    /**
     * @param array<array-key, mixed> $branch
     */
    private static function firstId(array $branch, string $prefix): string
    {
        $key = (string)array_key_first($branch);
        $value = $branch[$key] ?? null;

        return is_array($value) && $value !== [] ? self::firstId($value, $prefix . '.' . $key) : $prefix . '.' . $key;
    }

    /**
     * @param array<array-key, mixed> $tree
     * @return array<string, mixed>
     */
    private static function sorted(array $tree): array
    {
        $result = [];
        foreach ($tree as $key => $value) {
            $result[(string)$key] = is_array($value) ? self::sorted($value) : $value;
        }
        ksort($result, SORT_STRING);

        return $result;
    }
}
