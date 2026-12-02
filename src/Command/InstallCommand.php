<?php

declare(strict_types=1);

namespace EugeneErg\SymfonyIcuI18nTranslator\Command;

use Doctrine\DBAL\Exception;
use EugeneErg\DbalIcuI18nTranslator\DbalStorage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function count;

/**
 * bin/console icu-i18n:install — creates the translator's tables, or brings them up to date.
 */
#[AsCommand(name: 'icu-i18n:install', description: "Create the translator's tables or bring them up to date")]
final class InstallCommand extends Command
{
    public function __construct(private readonly DbalStorage $storage)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dump-sql', null, InputOption::VALUE_NONE, 'print the statements instead of running them (for a migration of yours)');
    }

    /**
     * @throws Exception
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $schema = $this->storage->schema();

        if ((bool) $input->getOption('dump-sql')) {
            foreach ($schema->sql($this->storage->connection) as $statement) {
                $io->writeln($statement . ';');
            }

            return self::SUCCESS;
        }

        $statements = $schema->install($this->storage->connection);
        $io->success(count($statements) === 0 ? 'The tables are up to date.' : count($statements) . ' statement(s) run.');

        return self::SUCCESS;
    }
}
