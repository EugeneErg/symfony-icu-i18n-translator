<?php

declare(strict_types=1);

namespace Tests;

use Doctrine\DBAL\DriverManager;
use EugeneErg\DbalIcuI18nTranslator\DbalStorage;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\SymfonyIcuI18nTranslator\Command\SyncCommand;
use EugeneErg\SyncIcuI18nTranslator\CatalogSync;
use EugeneErg\SyncIcuI18nTranslator\FilePattern;
use EugeneErg\YamlFormatterIcuI18nTranslator\YamlFormatter;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Tests\App\Kernel;
use Tests\App\RecordingLogger;
use Tests\App\RefusingTranslator;

use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function sys_get_temp_dir;
use function uniqid;

/**
 * The bundle in an application: services, tables, the sync of translations/.
 *
 * @internal
 */
final class BundleTest extends TestCase
{
    private string $folder = '';

    private Kernel|null $kernel = null;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/icu-bundle-' . uniqid();
        mkdir($this->folder . '/translations', 0o777, true);
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        (new Filesystem())->remove($this->folder);
    }

    #[Test]
    public function theTranslatorIsAServiceWithTheProvidersAndFormatsOfTheApplication(): void
    {
        $container = $this->boot()->getContainer();
        $this->console('icu-i18n:install');

        $translator = $container->get(Translator::class);
        $this->assertInstanceOf(Translator::class, $translator);
        $this->assertSame('Привет', $translator->translateText('Hello', 'ru', 'en'), 'the dictionary is a provider: autoconfigured');
        $this->assertInstanceOf(DictionaryTranslator::class, $container->get(DictionaryTranslator::class));
        $translator->addFile('yaml', 'messages', "hello: Hello\n", 'en');
        $this->assertSame("hello: Привет\n", $translator->getFile('yaml', 'messages', 'ru'), 'yaml is a format by default');
        $this->assertSame([], $translator->addFile('custom', 'app', '', 'en')->imported, 'a formatter of the application, by its attribute');
    }

    /**
     * The provider asked first has a wrong key; the dictionary behind it translates.
     */
    #[Test]
    public function aProviderThatFailsIsInTheLogOfTheApplication(): void
    {
        $container = $this->boot()->getContainer();
        $this->console('icu-i18n:install');
        $translator = $container->get(Translator::class);
        $this->assertInstanceOf(Translator::class, $translator);

        $this->assertSame('Привет', $translator->translateText('Hello', 'ru', 'en'));

        $logger = $container->get('logger');
        $this->assertInstanceOf(RecordingLogger::class, $logger);
        $this->assertContains('Translation provider Tests\\App\\FailingTranslator failed (en to ru): wrong key', $logger->records);
    }

    #[Test]
    public function installCreatesTheTablesOnTheConfiguredConnection(): void
    {
        $this->boot(['connection' => 'translations', 'table_prefix' => 'app_i18n_']);

        $this->assertStringContainsString('CREATE TABLE app_i18n_groups', $this->console('icu-i18n:install', ['--dump-sql' => true])->getDisplay());
        $this->assertStringContainsString('statement(s) run', $this->console('icu-i18n:install')->getDisplay());
        $this->assertStringContainsString('The tables are up to date.', $this->console('icu-i18n:install')->getDisplay());

        $statement = (new PDO('sqlite:' . $this->folder . '/translations.sqlite'))->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'app%' ORDER BY name");
        $this->assertNotFalse($statement);
        $this->assertSame(['app_i18n_group_translates', 'app_i18n_groups', 'app_i18n_paths', 'app_i18n_translates'], $statement->fetchAll(PDO::FETCH_COLUMN));
        $this->assertFileDoesNotExist($this->folder . '/app.sqlite', 'the default connection is not used');
    }

    #[Test]
    public function syncWritesTranslationsInEveryLanguage(): void
    {
        file_put_contents($this->folder . '/translations/messages+intl-icu.en.yaml', "hello: Hello\nnested:\n    save: Save\n");
        file_put_contents($this->folder . '/translations/validators+intl-icu.en.xlf', <<<'EOD'
            <?xml version="1.0" encoding="utf-8"?>
            <xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2">
              <file source-language="en" datatype="plaintext" original="file.ext">
                <body>
                  <trans-unit id="bye" resname="bye">
                    <source>Bye</source>
                  </trans-unit>
                </body>
              </file>
            </xliff>

            EOD);
        $this->boot(['locales' => ['en', 'ru']]);
        $this->console('icu-i18n:install');

        $dry = $this->console('icu-i18n:sync', ['--dry-run' => true]);
        $this->assertStringContainsString('would be created ' . $this->folder . '/translations/messages+intl-icu.ru.yaml', $dry->getDisplay());

        $tester = $this->console('icu-i18n:sync', ['--show-machine' => true]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('created   ' . $this->folder . '/translations/messages+intl-icu.ru.yaml (2 machine)', $tester->getDisplay());
        $this->assertStringContainsString('hello, nested.save', $tester->getDisplay());
        $this->assertStringContainsString('2 file(s) written; 3 text(s) by a provider', $tester->getDisplay());
        $this->assertSame("hello: Привет\nnested:\n    save: Сохранить\n", file_get_contents($this->folder . '/translations/messages+intl-icu.ru.yaml'));
        $this->assertStringContainsString('<target state="needs-review-translation">Пока</target>', (string) file_get_contents($this->folder . '/translations/validators+intl-icu.ru.xlf'));
    }

    #[Test]
    public function theWordsOfTheGlossaryAreTranslatedAgain(): void
    {
        file_put_contents($this->folder . '/translations/messages+intl-icu.en.yaml', "save: Save\n");
        $kernel = $this->boot(['locales' => ['ru']]);
        $this->console('icu-i18n:install');
        $this->console('icu-i18n:sync');
        $kernel->shutdown();
        (new Filesystem())->remove($this->folder . '/var/cache');
        $this->boot(['locales' => ['ru'], 'glossary' => ['keep' => ['Save'], 'terms' => ['check-out' => ['ru' => 'касса', 'pt-BR' => 'caixa']]]]);

        $this->assertStringContainsString('Translated again: 1.', $this->console('icu-i18n:sync', ['--retranslate' => ['save']])->getDisplay());
        $this->assertStringContainsString('save: Save', (string) file_get_contents($this->folder . '/translations/messages+intl-icu.ru.yaml'));
    }

    #[Test]
    public function aContextIsGivenByDomainAndKey(): void
    {
        file_put_contents($this->folder . '/translations/messages+intl-icu.en.yaml', "save: Save\norder:\n    save: Save\n");
        $kernel = $this->boot(['locales' => ['ru'], 'sync' => ['contexts' => ['messages.order.*' => 'an order', 'order.*' => 'a typo']]]);
        $this->console('icu-i18n:install');

        $this->assertStringContainsString('No message has these keys of the contexts: order.*.', $this->console('icu-i18n:sync')->getDisplay());
        $translator = $kernel->getContainer()->get(Translator::class);
        $this->assertInstanceOf(Translator::class, $translator);
        $this->assertSame([null, 'an order'], array_map(static fn (Group $group): string|null => $group->context, $translator->getGroups(10)));
    }

    #[Test]
    public function translationsLeftOutFailTheCommand(): void
    {
        file_put_contents($this->folder . '/translations/messages+intl-icu.en.yaml', "save: Save\n");
        $storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        $storage->schema()->install($storage->connection);
        $translator = $storage->translator([new RefusingTranslator()], ['yaml' => new YamlFormatter()]);
        $tester = new CommandTester(new SyncCommand(new CatalogSync($translator, $this->folder, [new FilePattern('translations/{domain}+intl-icu.{locale}.yaml', 'yaml')]), 'en', ['ru']));

        $this->assertSame(1, $tester->execute([]));
        $this->assertStringContainsString('Not written: save of', $tester->getDisplay());
        $this->assertStringContainsString('1 translation(s) were left out', $tester->getDisplay());
    }

    #[Test]
    public function syncNeedsLanguagesAndSourceFiles(): void
    {
        $this->assertStringContainsString('Nothing to do: set icu_i18n.locales', $this->console('icu-i18n:sync')->getDisplay());

        $tester = $this->console('icu-i18n:sync', ['--locale' => ['ru'], '--source' => 'de']);
        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('No files of the source language "de"', $tester->getDisplay());
    }

    /**
     * @param array<string, mixed> $config
     */
    private function boot(array $config = []): Kernel
    {
        $this->kernel = new Kernel($this->folder, $config);
        $this->kernel->boot();

        return $this->kernel;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function console(string $command, array $input = []): CommandTester
    {
        $kernel = $this->kernel ?? $this->boot();
        $tester = new CommandTester((new Application($kernel))->find($command));
        $tester->execute($input);

        return $tester;
    }
}
