<?php

declare(strict_types=1);

namespace EugeneErg\SymfonyIcuI18nTranslator\Attribute;

use Attribute;

/**
 * Registers a FormatterInterface service with the translator under a format name:
 * #[AsIcuFormatter('po')] final class MyPoFormatter implements FormatterInterface.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsIcuFormatter
{
    public function __construct(public string $format)
    {
    }
}
