<?php

declare(strict_types=1);

namespace EugeneErg\SymfonyIcuI18nTranslator;

use InvalidArgumentException;

use function is_array;
use function is_string;

/**
 * The processed configuration of the bundle, typed.
 *
 * @internal
 */
final readonly class BundleConfig
{
    /**
     * @param list<string> $locales
     * @param list<array{string, string, string|null, string|null}> $patterns template, format, name, what stands before the keys
     * @param array<array-key, string> $contexts by key
     * @param list<string> $names of the glossary, that stay as they are
     * @param array<array-key, array<string, string>> $terms of the glossary: term => language => translation
     */
    public function __construct(
        public string|null $connection,
        public string $tablePrefix,
        public string $source,
        public array $locales,
        public string $root,
        public array $patterns,
        public array $contexts,
        public array $names,
        public array $terms,
    ) {
    }

    /**
     * @param array<array-key, mixed> $config as the configuration tree gives it
     */
    public static function from(array $config): self
    {
        $sync = self::array($config, 'sync');
        $locales = [];
        $patterns = [];
        $contexts = [];
        $glossary = self::array($config, 'glossary');
        $names = [];
        $terms = [];

        foreach (self::array($config, 'locales') as $locale) {
            $locales[] = self::string($locale, 'locales');
        }

        foreach (self::array($sync, 'patterns') as $pattern) {
            $pattern = is_array($pattern) ? $pattern : throw new InvalidArgumentException('A pattern of icu_i18n.sync.patterns is not a map.');
            $name = $pattern['name'] ?? null;
            $keys = $pattern['keys'] ?? null;
            $patterns[] = [
                self::string($pattern['template'] ?? null, 'template'),
                self::string($pattern['format'] ?? null, 'format'),
                $name === null ? null : self::string($name, 'name'),
                $keys === null ? null : self::string($keys, 'keys'),
            ];
        }

        foreach (self::array($sync, 'contexts') as $key => $context) {
            $contexts[$key] = self::string($context, 'sync.contexts');
        }

        foreach (self::array($glossary, 'keep') as $name) {
            $names[] = self::string($name, 'glossary.keep');
        }

        foreach (self::array($glossary, 'terms') as $term => $translations) {
            foreach (is_array($translations) ? $translations : throw new InvalidArgumentException('icu_i18n.glossary.terms is not a map of maps.') as $locale => $translation) {
                $terms[$term][(string) $locale] = self::string($translation, 'glossary.terms');
            }
        }

        $connection = $config['connection'] ?? null;

        return new self(
            $connection === null ? null : self::string($connection, 'connection'),
            self::string($config['table_prefix'] ?? null, 'table_prefix'),
            self::string($config['source'] ?? null, 'source'),
            $locales,
            self::string($sync['root'] ?? null, 'sync.root'),
            $patterns,
            $contexts,
            $names,
            $terms,
        );
    }

    /**
     * @param array<array-key, mixed> $config
     *
     * @return array<array-key, mixed>
     */
    private static function array(array $config, string $key): array
    {
        $value = $config[$key] ?? [];

        return is_array($value) ? $value : throw new InvalidArgumentException('icu_i18n.' . $key . ' is not a list.');
    }

    private static function string(mixed $value, string $key): string
    {
        return is_string($value) ? $value : throw new InvalidArgumentException('icu_i18n.' . $key . ' is not a string.');
    }
}
