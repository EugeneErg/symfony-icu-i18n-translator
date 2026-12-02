<?php

declare(strict_types=1);

namespace Tests\App;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\SymfonyIcuI18nTranslator\Attribute\AsIcuFormatter;

/**
 * A formatter of the application, registered by its attribute.
 *
 * @internal
 */
#[AsIcuFormatter('custom')]
final readonly class PoLikeFormatter implements FormatterInterface
{
    public function languages(): FileLanguages
    {
        return FileLanguages::One;
    }

    public function parse(string $content, string $locale): TranslationFile
    {
        return TranslationFile::single($locale, new FilePathContainer());
    }

    public function format(TranslationFile $file): string
    {
        return '';
    }
}
