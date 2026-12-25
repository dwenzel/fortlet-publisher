<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Configuration;

/**
 * The content mapping of one site, read from its mapping file.
 */
final readonly class MappingConfiguration
{
    /**
     * @param array<string, TypeMapping> $pageTypes by page type (doktype)
     * @param array<string, TypeMapping> $contentTypes by content type (CType)
     * @param array<string, PropertyMapping>|null $navigation by navigation property; null when not configured
     * @param array<string, SharedDocumentMapping> $shared shared documents by name
     * @param array<string, MenuListMapping> $menus menu lists by name
     * @param array<string, TypeMapping> $records independent items by table
     * @param array<string, SinglePageMapping> $singlePages entries for single pages by name, in the order of the file
     */
    public function __construct(
        public string $file,
        public ?TypeMapping $defaultPage,
        public array $pageTypes,
        public array $contentTypes,
        public ?array $navigation = null,
        public array $shared = [],
        public array $menus = [],
        public array $records = [],
        public array $singlePages = [],
    ) {}

    public function forPageType(int|string $pageType): ?TypeMapping
    {
        return $this->pageTypes[(string)$pageType] ?? $this->defaultPage;
    }

    public function forContentType(string $contentType): ?TypeMapping
    {
        return $this->contentTypes[$contentType] ?? null;
    }

    /**
     * The mapping of the records of a table that are published as independent items.
     */
    public function forTable(string $table): ?TypeMapping
    {
        return $this->records[$table] ?? null;
    }

    /**
     * Fields through which content elements name their parent element. Elements
     * with a parent are not placed in the page's columns.
     *
     * @return list<string>
     */
    public function parentFields(): array
    {
        $fields = [];
        foreach ($this->contentTypes as $mapping) {
            foreach ($mapping->slots as $slot) {
                if ($slot->parentField !== null) {
                    $fields[$slot->parentField] = true;
                }
            }
        }

        return array_keys($fields);
    }
}
