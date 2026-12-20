<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Configuration;

/**
 * The mapping file of a site is missing, cannot be parsed or does not follow the format.
 */
final class InvalidMappingFile extends \RuntimeException
{
    /**
     * @param list<MappingProblem> $problems
     */
    public function __construct(
        public readonly string $mappingFile,
        public readonly array $problems,
        public readonly bool $notFound = false,
    ) {
        parent::__construct(
            sprintf('The mapping file "%s" is invalid: %s', $mappingFile, implode('; ', array_map('strval', $problems))),
            1797770001,
        );
    }

    public static function notFound(string $file): self
    {
        return new self($file, [new MappingProblem('', 'the file was not found')], true);
    }

    public function firstProblem(): MappingProblem
    {
        return $this->problems[0] ?? new MappingProblem('', 'unknown problem');
    }
}
