<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Command;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\TargetClient;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingProblem;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Mapping\TypeCheck;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\SinglePages;
use Dwenzel\FortletPublisher\Menu\MenuLists;
use Dwenzel\FortletPublisher\Shared\SharedDocumentProblem;
use Dwenzel\FortletPublisher\Shared\SharedSourceRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Checks the mapping file of a site, computes its shared documents once for the default
 * language and the menu lists of its root page, and, given a target, checks its types and
 * slots against the target.
 */
#[AsCommand(name: 'fortlet:mapping:check', description: 'Check the Fortlet mapping file of a site, and optionally its types against a target')]
final class CheckMappingCommand extends Command
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly MappingRegistry $mappings,
        private readonly TargetRegistry $targetRegistry,
        private readonly TargetClient $client,
        private readonly TypeCheck $typeCheck,
        private readonly SharedSourceRegistry $sharedSources,
        private readonly MenuLists $menuLists,
        private readonly SinglePages $singlePages,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('site', InputArgument::REQUIRED, 'Identifier of the site')
            ->addArgument('target', InputArgument::OPTIONAL, 'Identifier of a target of the site to check the types against');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $siteIdentifier = $input->getArgument('site');
        $siteIdentifier = is_string($siteIdentifier) ? $siteIdentifier : '';
        try {
            $site = $this->siteFinder->getSiteByIdentifier($siteIdentifier);
        } catch (SiteNotFoundException) {
            $io->error(sprintf('There is no site "%s".', $siteIdentifier));

            return Command::FAILURE;
        }
        try {
            $mapping = $this->mappings->forSite($site);
        } catch (InvalidMappingFile $e) {
            return $this->report($io, $e->mappingFile, $e->problems);
        }
        if ($mapping === null) {
            $io->note(sprintf('Site "%s" has no mapping file; its pages are published with their structure only.', $siteIdentifier));

            return Command::SUCCESS;
        }

        $sharedProblems = [];
        $sharedWarnings = [];
        foreach ($mapping->shared as $document) {
            try {
                $computed = $this->sharedSources->get($document->source)->document($site, $site->getDefaultLanguage(), $document->options);
                foreach ($computed->warnings as $warning) {
                    $sharedWarnings[] = $document->location . ': ' . $warning;
                }
            } catch (SharedDocumentProblem $problem) {
                $sharedProblems[] = new MappingProblem($document->location, $problem->getMessage());
            }
        }
        foreach ($mapping->records as $table => $records) {
            if (!Tca::exists($table)) {
                $sharedProblems[] = new MappingProblem($records->location, sprintf('there is no table "%s"', $table));
            }
        }
        $root = BackendUtility::getRecord('pages', $site->getRootPageId());
        if ($mapping->menus !== [] && is_array($root)) {
            try {
                $this->menuLists->forPage($mapping, $root, $site->getRootPageId(), $site, (string)$this->targetRegistry->forSite($site)->idNamespace);
            } catch (NotPublishable $problem) {
                $sharedProblems[] = new MappingProblem('pages.navigation.menus', $problem->getMessage());
            }
        }
        $sharedWarnings = [...$sharedWarnings, ...$this->singlePageWarnings($mapping, $site)];
        $notices = $this->publishingNotices($mapping);
        if ($notices !== []) {
            $io->note($notices);
        }
        if ($sharedWarnings !== []) {
            $io->warning($sharedWarnings);
        }
        if ($sharedProblems !== []) {
            return $this->report($io, $mapping->file, $sharedProblems);
        }

        $targetIdentifier = $input->getArgument('target');
        if (!is_string($targetIdentifier) || $targetIdentifier === '') {
            $io->success(sprintf('The mapping file %s is valid.', $mapping->file));

            return Command::SUCCESS;
        }
        $target = $this->targetRegistry->forSite($site)->get($targetIdentifier);
        if ($target === null) {
            $io->error(sprintf('Site "%s" has no usable target "%s".', $siteIdentifier, $targetIdentifier));

            return Command::FAILURE;
        }
        $types = $this->client->types($target);
        if ($types instanceof Outcome) {
            $io->error(sprintf('The types of target "%s" could not be read: %s', $target->label, $types->message));

            return Command::FAILURE;
        }
        $problems = $this->typeCheck->mappingProblems($mapping, $types);
        if ($problems !== []) {
            return $this->report($io, $mapping->file, $problems);
        }
        $io->success(sprintf('The mapping file %s is valid, and %s defines all its types and slots.', $mapping->file, $target->label));

        return Command::SUCCESS;
    }

    /**
     * Entries of `pages.single` that name no page of the site, or the same page as an earlier
     * entry. They apply to no page, and the mapping file stays valid.
     *
     * @return list<string>
     */
    private function singlePageWarnings(MappingConfiguration $mapping, Site $site): array
    {
        $warnings = [];
        $named = [];
        foreach ($mapping->singlePages as $name => $entry) {
            $location = $entry->mapping->location;
            $uid = $this->singlePages->pageUid($entry, $site);
            if ($uid === null || !$this->isDefaultPageOfSite($uid, $site)) {
                $warnings[] = sprintf('%s: the entry "%s" names no page of the site', $location, $name);
                continue;
            }
            if (isset($named[$uid])) {
                $warnings[] = sprintf('%s: the entry "%s" names the same page as "%s" and does not apply', $location, $name, $named[$uid]);
                continue;
            }
            $named[$uid] = $name;
        }

        return $warnings;
    }

    /**
     * Entries of `records` that do not choose their publishing mode. They are published in the
     * mode `own`, and the mapping file stays valid.
     *
     * @return list<string>
     */
    private function publishingNotices(MappingConfiguration $mapping): array
    {
        $notices = [];
        foreach ($mapping->records as $records) {
            if ($records->publish === null) {
                $notices[] = sprintf(
                    '%s: no publish mode is chosen; its records are published in the mode "own" by default. Choose withPages or own.',
                    $records->location,
                );
            }
        }

        return $notices;
    }

    private function isDefaultPageOfSite(int $uid, Site $site): bool
    {
        $page = BackendUtility::getRecord('pages', $uid, 'uid,sys_language_uid');
        if (!is_array($page) || Tca::int($page['sys_language_uid'] ?? null) !== 0) {
            return false;
        }
        try {
            return $this->siteFinder->getSiteByPageId($uid)->getIdentifier() === $site->getIdentifier();
        } catch (SiteNotFoundException) {
            return false;
        }
    }

    /**
     * @param list<MappingProblem> $problems
     */
    private function report(SymfonyStyle $io, string $file, array $problems): int
    {
        $io->error(sprintf('The mapping file %s has %d problem(s):', $file, count($problems)));
        $io->listing(array_map('strval', $problems));

        return Command::FAILURE;
    }
}
