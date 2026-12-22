<?php

declare(strict_types=1);

namespace Tests\App;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;

/**
 * A provider that translates nothing it is asked.
 */
final class RefusingTranslator implements TranslatorInterface
{
    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        return true;
    }

    public function translate(TranslationRequest $request): TranslationResult
    {
        return new TranslationResult([]);
    }
}
