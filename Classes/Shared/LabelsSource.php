<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Shared;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Interface labels from translation files. The files are merged in the given order, a
 * later file overriding labels with the same id, and nested by the dotted parts of the
 * ids: `label.menu.open` becomes `{label: {menu: {open: …}}}`.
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

    public function document(Site $site, SiteLanguage $language, array $options): array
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

        return self::nest($labels);
    }

    /**
     * @param array<string, string> $labels by dotted id
     * @return array<string, mixed>
     * @throws SharedDocumentProblem
     */
    public static function nest(array $labels, string $prefix = ''): array
    {
        $leaves = [];
        $groups = [];
        foreach ($labels as $id => $text) {
            $id = (string)$id;
            $dot = strpos($id, '.');
            if ($dot === false) {
                $leaves[$id] = $text;
            } else {
                $groups[substr($id, 0, $dot)][substr($id, $dot + 1)] = $text;
            }
        }
        $tree = [];
        foreach ($leaves as $key => $text) {
            if (isset($groups[$key])) {
                throw self::conflict($prefix . $key, $prefix . $key . '.' . array_key_first($groups[$key]));
            }
            $tree[$key] = $text;
        }
        foreach ($groups as $key => $group) {
            $tree[$key] = self::nest($group, $prefix . $key . '.');
        }
        ksort($tree, SORT_STRING);

        return $tree;
    }

    private static function conflict(string $label, string $longer): SharedDocumentProblem
    {
        return new SharedDocumentProblem(sprintf(
            'The label "%s" is also the start of the label "%s"; ids must not be both',
            $label,
            $longer,
        ));
    }
}
