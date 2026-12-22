<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Shared;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\TargetClient;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\FileUsageCollector;
use Dwenzel\FortletPublisher\Mapping\LocaleFormat;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Publishes the shared documents of a site's mapping to a target: a document per language
 * once for each language of the site with its locale, a global one once without locale.
 * Each document and locale is a request of its own; a failure does not stop the others.
 * For a target that receives uploaded files, the files a document names are uploaded first.
 */
final readonly class SharedPublisher
{
    public function __construct(
        private SharedSourceRegistry $sources,
        private TargetClient $client,
        private FileUsageCollector $usage,
        private FileUploader $uploader,
    ) {}

    /**
     * @return list<SharedResult>
     */
    public function publish(Site $site, MappingConfiguration $mapping, Target $target): array
    {
        $results = [];
        foreach ($mapping->shared as $document) {
            $source = $this->sources->get($document->source);
            $languages = $document->perLanguage
                ? array_filter($site->getLanguages(), static fn($language): bool => $target->publishesLanguage($language->getLanguageId()))
                : [$site->getDefaultLanguage()];
            foreach ($languages as $language) {
                $locale = $document->perLanguage ? LocaleFormat::of($language) : null;
                $warnings = [];
                try {
                    [$computed, $files] = $this->usage->collect(
                        static fn(): SharedDocument => $source->document($site, $language, $document->options, $target),
                    );
                    $warnings = $computed->warnings;
                    $outcome = $this->uploader->upload($target, $files)->outcomeFor($files)
                        ?? $this->client->publishShared($target, $document->name, $locale, $computed->data);
                } catch (SharedDocumentProblem $problem) {
                    $outcome = Outcome::failed(null, $problem->getMessage());
                }
                $results[] = new SharedResult($target->identifier, $document->name, $locale, $outcome, $warnings);
            }
        }

        return $results;
    }
}
