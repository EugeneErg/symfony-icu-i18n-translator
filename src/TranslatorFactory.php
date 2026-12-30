<?php

declare(strict_types=1);

namespace EugeneErg\SymfonyIcuI18nTranslator;

use EugeneErg\DbalIcuI18nTranslator\DbalStorage;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\MessageTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

use function is_string;
use function iterator_to_array;

/**
 * Builds the translator service from the tagged providers and formatters.
 *
 * @internal
 */
final readonly class TranslatorFactory
{
    /**
     * @param iterable<MessageTranslatorInterface|TranslatorInterface> $providers in order of priority
     * @param iterable<FormatterInterface> $formatters keyed by format
     */
    public static function create(DbalStorage $storage, iterable $providers, iterable $formatters, Glossary $glossary, LoggerInterface|null $logger = null): Translator
    {
        $byFormat = [];

        foreach ($formatters as $format => $formatter) {
            if (is_string($format)) {
                $byFormat[$format] = $formatter;
            }
        }

        return $storage->translator(iterator_to_array($providers, false), $byFormat, glossary: $glossary, logger: $logger ?? new NullLogger());
    }
}
