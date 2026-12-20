<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Configuration;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The content mapping of a site, from the file named in its configuration:
 *
 * ```yaml
 * fortletMapping: 'EXT:my_sitepackage/Configuration/Fortlet/mapping.yaml'
 * ```
 *
 * A path without `EXT:` is relative to the project root. Each file is read
 * once per request.
 */
final class MappingRegistry
{
    public const MAPPING_KEY = 'fortletMapping';

    /** @var array<string, MappingConfiguration|InvalidMappingFile> */
    private array $loaded = [];

    public function __construct(
        private readonly MappingParser $parser,
    ) {}

    /**
     * Null for a site without mapping file.
     *
     * @throws InvalidMappingFile
     */
    public function forSite(Site $site): ?MappingConfiguration
    {
        $configured = $site->getConfiguration()[self::MAPPING_KEY] ?? null;
        if ($configured === null || $configured === '') {
            return null;
        }
        if (!is_string($configured)) {
            throw new InvalidMappingFile(
                '(' . $site->getIdentifier() . ')',
                [new MappingProblem(self::MAPPING_KEY, 'the site configuration must name the mapping file as a string')],
            );
        }
        $result = $this->loaded[$configured] ??= $this->load($configured);
        if ($result instanceof InvalidMappingFile) {
            throw $result;
        }

        return $result;
    }

    private function load(string $configured): MappingConfiguration|InvalidMappingFile
    {
        $path = $this->resolve($configured);
        if ($path === null || !is_file($path) || !is_readable($path)) {
            return InvalidMappingFile::notFound($configured);
        }
        try {
            return $this->parser->parse($configured, Yaml::parseFile($path));
        } catch (ParseException $e) {
            return new InvalidMappingFile($configured, [new MappingProblem('line ' . $e->getParsedLine(), $e->getMessage())]);
        } catch (InvalidMappingFile $e) {
            return $e;
        }
    }

    private function resolve(string $configured): ?string
    {
        if (str_starts_with($configured, 'EXT:')) {
            $path = GeneralUtility::getFileAbsFileName($configured);

            return $path === '' ? null : $path;
        }
        if (str_starts_with($configured, '/')) {
            return $configured;
        }

        return Environment::getProjectPath() . '/' . $configured;
    }
}
