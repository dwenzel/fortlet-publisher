<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Configuration;

/**
 * A Fortlet server that a site publishes to.
 *
 * The API key is only handed out through apiKey(); it is left out of
 * debug output so that it does not end up in logs. With external files, file addresses in
 * the data sent to the target are completed with $fileBaseUrl, if set; with uploaded files,
 * files are uploaded to the target and named by their managed address.
 */
final readonly class Target
{
    public function __construct(
        public string $siteIdentifier,
        public string $identifier,
        public string $label,
        public string $baseUrl,
        private string $apiKey,
        public ?string $fileBaseUrl = null,
        /** @var list<int> ids of the site languages published to this target; the default language always */
        public array $languages = [0],
        public FileDelivery $files = FileDelivery::External,
        /** whether pages are sent with their lifetime for browser caches (`cache`) */
        public bool $pageLifetimes = true,
    ) {}

    public function uploadsFiles(): bool
    {
        return $this->files === FileDelivery::Upload;
    }

    public function publishesLanguage(int $languageId): bool
    {
        return in_array($languageId, $this->languages, true);
    }

    public function apiKey(): string
    {
        return $this->apiKey;
    }

    /**
     * Absolute URL of an API path on this target, e.g. "/api/v1/backend/pages".
     */
    public function url(string $path): string
    {
        return rtrim($this->baseUrl, '/') . '/' . ltrim($path, '/');
    }

    /**
     * @return array<string, ?string>
     */
    public function __debugInfo(): array
    {
        return [
            'siteIdentifier' => $this->siteIdentifier,
            'identifier' => $this->identifier,
            'label' => $this->label,
            'baseUrl' => $this->baseUrl,
            'apiKey' => '***',
            'fileBaseUrl' => $this->fileBaseUrl,
            'languages' => implode(',', $this->languages),
            'files' => $this->files->value,
            'pageLifetimes' => $this->pageLifetimes ? 'true' : 'false',
        ];
    }
}
