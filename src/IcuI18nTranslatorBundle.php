<?php

declare(strict_types=1);

namespace EugeneErg\SymfonyIcuI18nTranslator;

use EugeneErg\DbalIcuI18nTranslator\DbalStorage;
use EugeneErg\DbalIcuI18nTranslator\Tables;
use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\MessageTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\SymfonyIcuI18nTranslator\Attribute\AsIcuFormatter;
use EugeneErg\SymfonyIcuI18nTranslator\Command\InstallCommand;
use EugeneErg\SymfonyIcuI18nTranslator\Command\SyncCommand;
use EugeneErg\SyncIcuI18nTranslator\CatalogSync;
use EugeneErg\SyncIcuI18nTranslator\FilePattern;
use EugeneErg\XliffFormatterIcuI18nTranslator\XliffFormatter;
use EugeneErg\YamlFormatterIcuI18nTranslator\YamlFormatter;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * The translator as a service:
 * - storage on a Doctrine DBAL connection (bin/console icu-i18n:install creates the tables);
 * - providers: every service implementing TranslatorInterface or MessageTranslatorInterface, by priority;
 * - formats: 'yaml' and 'xlf' by default, more with #[AsIcuFormatter('name')] or the icu_i18n.formatter tag;
 * - bin/console icu-i18n:sync writes translations/ in every configured language.
 */
final class IcuI18nTranslatorBundle extends AbstractBundle
{
    public const PROVIDER_TAG = 'icu_i18n.provider';

    public const FORMATTER_TAG = 'icu_i18n.formatter';

    protected string $extensionAlias = 'icu_i18n';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
            ->scalarNode('connection')->defaultNull()->info('The Doctrine DBAL connection; null: the default one')->end()
            ->scalarNode('table_prefix')->defaultValue('icu_i18n_')->end()
            ->scalarNode('source')->defaultValue('%kernel.default_locale%')->info('The language translations/ is written in')->end()
            ->arrayNode('locales')->scalarPrototype()->end()->info('The languages icu-i18n:sync writes')->end()
            ->arrayNode('glossary')
            ->addDefaultsIfNotSet()
            ->children()
            ->arrayNode('keep')->scalarPrototype()->end()->info('Names no translation changes: Acme Pay')->end()
            ->arrayNode('terms')
            ->info('Words with a translation of their own, by language: checkout: { ru: оформление заказа }')
            ->normalizeKeys(false)
            ->arrayPrototype()
            ->normalizeKeys(false)
            ->scalarPrototype()->end()
            ->end()
            ->end()
            ->end()
            ->end()
            ->arrayNode('sync')
            ->addDefaultsIfNotSet()
            ->children()
            ->scalarNode('root')->defaultValue('%kernel.project_dir%')->end()
            ->arrayNode('patterns')
            ->info('Where the files are: a template with {locale}, a format and optionally the name the translator keeps the file under')
            ->arrayPrototype()
            ->children()
            ->scalarNode('template')->isRequired()->cannotBeEmpty()->end()
            ->scalarNode('format')->isRequired()->cannotBeEmpty()->end()
            ->scalarNode('name')->defaultNull()->end()
            ->scalarNode('keys')->defaultNull()->info('What stands before the keys of a file in the contexts: "{domain}."')->end()
            ->end()
            ->end()
            ->defaultValue([
                ['template' => 'translations/{domain}+intl-icu.{locale}.yaml', 'format' => 'yaml', 'name' => null, 'keys' => '{domain}.'],
                ['template' => 'translations/{domain}+intl-icu.{locale}.xlf', 'format' => 'xlf', 'name' => null, 'keys' => '{domain}.'],
            ])
            ->end()
            ->arrayNode('contexts')
            ->info('What messages are about, by domain and key: messages.order.status.*: state of an order')
            ->normalizeKeys(false)
            ->scalarPrototype()->end()
            ->end()
            ->end()
            ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $config = BundleConfig::from($config);

        $builder->registerForAutoconfiguration(TranslatorInterface::class)->addTag(self::PROVIDER_TAG);
        $builder->registerForAutoconfiguration(MessageTranslatorInterface::class)->addTag(self::PROVIDER_TAG);
        $builder->registerAttributeForAutoconfiguration(
            AsIcuFormatter::class,
            static function (ChildDefinition $definition, AsIcuFormatter $attribute): void {
                $definition->addTag(self::FORMATTER_TAG, ['format' => $attribute->format]);
            },
        );

        $services = $container->services();
        $connection = $config->connection === null ? 'database_connection' : 'doctrine.dbal.' . $config->connection . '_connection';

        $services->set(DbalStorage::class)
            ->args([service($connection), inline_service(Tables::class)->args([$config->tablePrefix])]);

        $services->set('icu_i18n.formatter.yaml', YamlFormatter::class)->tag(self::FORMATTER_TAG, ['format' => 'yaml']);
        $services->set('icu_i18n.formatter.xlf', XliffFormatter::class)->tag(self::FORMATTER_TAG, ['format' => 'xlf']);

        $services->set(Translator::class)
            ->factory([TranslatorFactory::class, 'create'])
            ->args([
                service(DbalStorage::class),
                tagged_iterator(self::PROVIDER_TAG),
                tagged_iterator(self::FORMATTER_TAG, 'format'),
                inline_service(Glossary::class)->args([$config->names, $config->terms]),
                service('logger')->nullOnInvalid(),
            ])
            ->public();

        $patterns = [];

        foreach ($config->patterns as [$template, $format, $name, $keys]) {
            $patterns[] = inline_service(FilePattern::class)->args([$template, $format, $name])->arg('$keys', $keys);
        }

        $services->set(CatalogSync::class)
            ->args([service(Translator::class), $config->root, $patterns, $config->contexts])
            ->public();

        $services->set(SyncCommand::class)
            ->args([service(CatalogSync::class), $config->source, $config->locales])
            ->tag('console.command');

        $services->set(InstallCommand::class)
            ->args([service(DbalStorage::class)])
            ->tag('console.command');
    }
}
