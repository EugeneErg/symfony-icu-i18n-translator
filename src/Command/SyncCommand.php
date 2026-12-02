<?php

declare(strict_types=1);

namespace EugeneErg\SymfonyIcuI18nTranslator\Command;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\SyncIcuI18nTranslator\CatalogSync;
use EugeneErg\SyncIcuI18nTranslator\SyncAction;
use EugeneErg\SyncIcuI18nTranslator\SyncedFile;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function array_filter;
use function array_map;
use function array_sum;
use function count;
use function implode;
use function is_string;
use function sprintf;

/**
 * bin/console icu-i18n:sync — writes the translations of translations/ from its source language.
 */
#[AsCommand(name: 'icu-i18n:sync', description: 'Translate translations/ into the configured languages, keeping what people wrote')]
final class SyncCommand extends Command
{
    /**
     * @param list<string> $locales
     */
    public function __construct(
        private readonly CatalogSync $sync,
        private readonly string $source,
        private readonly array $locales,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('source', null, InputOption::VALUE_REQUIRED, 'the language the files are written in (default: icu_i18n.source)')
            ->addOption('locale', null, InputOption::VALUE_REQUIRED|InputOption::VALUE_IS_ARRAY, 'the languages to write (default: icu_i18n.locales)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'list the files that would be written, translate nothing')
            ->addOption('show-machine', null, InputOption::VALUE_NONE, 'list the keys a provider translated');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $source = $input->getOption('source');
        $source = is_string($source) && $source !== '' ? $source : $this->source;

        /** @var list<string> $given */
        $given = $input->getOption('locale');
        $locales = $given !== [] ? $given : $this->locales;
        $dryRun = (bool) $input->getOption('dry-run');

        if ($locales === []) {
            $io->error('Nothing to do: set icu_i18n.locales or pass --locale.');

            return self::FAILURE;
        }

        try {
            $results = $this->sync->sync($source, $locales, $dryRun);
        } catch (TranslatorExceptionInterface $exception) {
            $io->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($results as $result) {
            $machine = count($result->machineKeys);
            $io->writeln(sprintf(
                '%-9s %s%s',
                $dryRun ? 'would be ' . $result->action->value : $result->action->value,
                $result->path,
                $machine === 0 ? '' : " ({$machine} machine)",
            ));

            if ($machine > 0 && (bool) $input->getOption('show-machine')) {
                $io->writeln('          ' . implode(', ', $result->machineKeys));
            }
        }

        if (!$dryRun) {
            $written = count(array_filter($results, static fn (SyncedFile $result): bool => $result->action !== SyncAction::Unchanged));
            $machine = array_sum(array_map(static fn (SyncedFile $result): int => count($result->machineKeys), $results));
            $io->success("{$written} file(s) written; {$machine} text(s) translated by a provider" . ($machine > 0 ? ': review them (--show-machine).' : '.'));
        }

        return self::SUCCESS;
    }
}
