<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Command;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Shared\SharedPublisher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Publishes the shared documents of a site to one of its targets or to all of them.
 */
#[AsCommand(name: 'fortlet:shared:publish', description: 'Publish the shared documents of a site, such as interface labels, to its Fortlet targets')]
final class PublishSharedCommand extends Command
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly MappingRegistry $mappings,
        private readonly TargetRegistry $targetRegistry,
        private readonly SharedPublisher $publisher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('site', InputArgument::REQUIRED, 'Identifier of the site')
            ->addArgument('target', InputArgument::OPTIONAL, 'Identifier of a target of the site; all targets when left out');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $siteIdentifier = $input->getArgument('site');
        $siteIdentifier = is_string($siteIdentifier) ? $siteIdentifier : '';
        try {
            $site = $this->siteFinder->getSiteByIdentifier($siteIdentifier);
            $mapping = $this->mappings->forSite($site);
        } catch (SiteNotFoundException) {
            $io->error(sprintf('There is no site "%s".', $siteIdentifier));

            return Command::FAILURE;
        } catch (InvalidMappingFile $e) {
            $io->error(sprintf('The mapping file %s is not valid; check it with fortlet:mapping:check.', $e->mappingFile));

            return Command::FAILURE;
        }
        if ($mapping === null || $mapping->shared === []) {
            $io->note(sprintf('Site "%s" has no shared documents in its mapping file.', $siteIdentifier));

            return Command::SUCCESS;
        }

        $siteTargets = $this->targetRegistry->forSite($site);
        $targetIdentifier = $input->getArgument('target');
        if (is_string($targetIdentifier) && $targetIdentifier !== '') {
            $target = $siteTargets->get($targetIdentifier);
            if ($target === null) {
                $io->error(sprintf('Site "%s" has no usable target "%s".', $siteIdentifier, $targetIdentifier));

                return Command::FAILURE;
            }
            $targets = [$target];
        } else {
            $targets = $siteTargets->targets;
        }
        if ($targets === []) {
            $io->error(sprintf('Site "%s" has no usable target.', $siteIdentifier));

            return Command::FAILURE;
        }

        $failed = 0;
        $rows = [];
        $warnings = [];
        foreach ($targets as $target) {
            foreach ($this->publisher->publish($site, $mapping, $target) as $result) {
                $success = $result->outcome->isSuccess();
                $failed += $success ? 0 : 1;
                $rows[] = [$target->label, $result->label(), $success ? 'published' : $result->outcome->kind->value . ': ' . $result->outcome->message];
                foreach ($result->warnings as $warning) {
                    $warnings[$result->label() . ': ' . $warning] = true;
                }
            }
        }
        $io->table(['Target', 'Document', 'Result'], $rows);
        if ($warnings !== []) {
            $io->warning(array_keys($warnings));
        }
        if ($failed > 0) {
            $io->error(sprintf('%d of %d shared document(s) could not be published.', $failed, count($rows)));

            return Command::FAILURE;
        }
        $io->success(sprintf('%d shared document(s) published.', count($rows)));

        return Command::SUCCESS;
    }
}
