<?php

declare(strict_types=1);

namespace Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\SymfonyIcuI18nTranslator\IcuI18nTranslatorBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

/**
 * An application of a project folder of its own, with a dictionary as its provider.
 *
 * @internal
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $bundleConfig the icu_i18n configuration
     */
    public function __construct(private readonly string $folder, private readonly array $bundleConfig = [])
    {
        parent::__construct('test', true);
    }

    /**
     * The concrete bundles: their interface moved in Symfony 8.1, and the test runs on 6.4 to 8.
     *
     * @return iterable<DoctrineBundle|FrameworkBundle|IcuI18nTranslatorBundle>
     */
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();

        yield new DoctrineBundle();

        yield new IcuI18nTranslatorBundle();
    }

    public function getProjectDir(): string
    {
        return $this->folder;
    }

    public function getCacheDir(): string
    {
        return $this->folder . '/var/cache';
    }

    public function getLogDir(): string
    {
        return $this->folder . '/var/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['test' => true, 'secret' => 'test', 'default_locale' => 'en', 'http_method_override' => false, 'handle_all_throwables' => true, 'php_errors' => ['log' => true]]);
        $container->extension('doctrine', ['dbal' => [
            'default_connection' => 'default',
            'connections' => [
                'default' => ['url' => 'sqlite:///' . $this->folder . '/app.sqlite'],
                'translations' => ['url' => 'sqlite:///' . $this->folder . '/translations.sqlite'],
            ],
        ]]);
        $container->extension('icu_i18n', $this->bundleConfig);
        // without it Symfony's default logger writes Doctrine's queries to stderr (DoctrineBundle 3)
        $container->services()->set('logger', RecordingLogger::class)->public();
        $container->services()
            ->set(FailingTranslator::class)
            ->tag(IcuI18nTranslatorBundle::PROVIDER_TAG, ['priority' => 10]);
        $container->services()
            ->set(DictionaryTranslator::class)
            ->args([['Hello' => 'Привет', 'Bye' => 'Пока', 'Save' => 'Сохранить']])
            ->autoconfigure()
            ->public();
        $container->services()
            ->set(PoLikeFormatter::class)
            ->autoconfigure();
    }
}
