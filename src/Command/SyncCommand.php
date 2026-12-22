<?php

declare(strict_types=1);

namespace EugeneErg\SymfonyIcuI18nTranslator\Command;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\SyncIcuI18nTranslator\CatalogSync;
use EugeneErg\SyncIcuI18nTranslator\SyncReport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function is_string;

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
            ->addOption('show-machine', null, InputOption::VALUE_NONE, 'list the keys a provider translated')
            ->addOption('retranslate', null, InputOption::VALUE_REQUIRED|InputOption::VALUE_IS_ARRAY, 'translate the messages with this word again, but for what people wrote');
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

        /** @var list<string> $retranslate */
        $retranslate = $input->getOption('retranslate');

        if ($locales === []) {
            $io->error('Nothing to do: set icu_i18n.locales or pass --locale.');

            return self::FAILURE;
        }

        try {
            $result = $this->sync->sync($source, $locales, $dryRun, $retranslate);
        } catch (TranslatorExceptionInterface $exception) {
            $io->error($exception->getMessage());

            return self::FAILURE;
        }

        $report = SyncReport::of($result, $dryRun, (bool) $input->getOption('show-machine'));
        $io->writeln($report->lines);

        if ($report->warnings !== []) {
            $io->warning($report->warnings);
        }

        if ($report->error !== null) {
            $io->error([...($report->summary === null ? [] : [$report->summary]), $report->error]);

            return self::FAILURE;
        }

        if ($report->summary !== null) {
            $io->success($report->summary);
        }

        return self::SUCCESS;
    }
}
