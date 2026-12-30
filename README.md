# symfony-icu-i18n-translator

A Symfony bundle for [eugene-erg/icu-i18n-translator](https://github.com/EugeneErg/icu-i18n-translator): the
translator as a service, its memory in your database through Doctrine DBAL, providers and formats by tags, and
`bin/console icu-i18n:sync`, which translates `translations/` into every language you configure.

```bash
composer require eugene-erg/symfony-icu-i18n-translator
bin/console icu-i18n:install          # the tables, on the Doctrine connection
```

Requires PHP 8.2+, Symfony 6.4, 7 or 8 and DoctrineBundle. Register the bundle in `config/bundles.php` if Flex
does not:

```php
EugeneErg\SymfonyIcuI18nTranslator\IcuI18nTranslatorBundle::class => ['all' => true],
```

## Providers

Every service that implements `TranslatorInterface` (texts) or `MessageTranslatorInterface` (whole messages:
language models) is a provider; they are tried by tag priority. For example, Claude and the free Google endpoint:

```yaml
# config/services.yaml
services:
    EugeneErg\LlmIcuI18nTranslator\LlmTranslator:
        arguments: ['@EugeneErg\ClaudeIcuI18nTranslator\AnthropicApi']   # defined as you need it
        tags: [{ name: icu_i18n.provider, priority: 10 }]                   # first
```

A provider that fails (an expired key, a service that is down) is in the log of the application as a warning, though the
next one translates.

## Formats

`yaml` and `xlf` are registered, for Symfony's ICU files (`messages+intl-icu.en.yaml`, `….xlf`). Add others with
the `icu_i18n.formatter` tag and a `format` name:

```yaml
services:
    EugeneErg\PoFormatterIcuI18nTranslator\PoFormatter:
        tags: [{ name: icu_i18n.formatter, format: po }]
```

or, for a formatter of your own, with the `#[AsIcuFormatter('name')]` attribute on its class.

## Configuration

```yaml
# config/packages/icu_i18n.yaml
icu_i18n:
    connection: ~                 # a Doctrine DBAL connection name; the default one when empty
    table_prefix: icu_i18n_
    source: '%kernel.default_locale%'
    locales: [en, de, fr, ru]     # the languages icu-i18n:sync writes
    sync:
        root: '%kernel.project_dir%'
        patterns:                 # where the files are; these two are the default
            - { template: 'translations/{domain}+intl-icu.{locale}.yaml', format: yaml }
            - { template: 'translations/{domain}+intl-icu.{locale}.xlf', format: xlf }
```

A pattern is a path with `{locale}`, `{path}` (folders included) and other placeholders such as `{domain}`; see
[sync-icu-i18n-translator](https://github.com/EugeneErg/sync-icu-i18n-translator).

## Translating translations/

```bash
bin/console icu-i18n:sync                       # every language of icu_i18n.locales
bin/console icu-i18n:sync --locale=de --dry-run # which files would be written
bin/console icu-i18n:sync --show-machine        # which keys a provider translated
```

A missing file is created. An existing one is read first: what a person changed there becomes theirs and is
never sent to a provider again, and only missing texts are translated. XLIFF files are written over themselves
(notes, states and layout stay) and mark machine translations `needs-review-translation`; clear the mark in your
XLIFF editor to approve a text. YAML has no such mark: review its machine translations before you commit.

A translation that cannot be written, or that no provider made, is left out of its file and listed; the command then exits
with 1, so CI sees it. The next sync asks for it again.

## Contexts

One text may need two translations: "Save" of a document and "Save" of money. Say what a message is about by its domain and key:

```yaml
icu_i18n:
    sync:
        contexts:
            messages.order.status.*: state of an order
            '*.button': command on a button
```

`*` is any part of a key, dots included, and the first pattern that fits counts. For patterns of your own, `keys: '{domain}.'` says what
stands before the keys. The messages that got a new context are
translated again on the next sync; those a person wrote stay. Patterns no message has are named: a typo, perhaps.

## Glossary

Names no translation changes, and words with a translation of their own:

```yaml
icu_i18n:
    glossary:
        keep: ['Acme Pay', GitHub]
        terms:
            checkout: { ru: 'оформление заказа', de: Kasse }
```

- Names are guaranteed with every provider: they go as placeholders and come back as they were.
- Terms are given to the providers that can follow them: language models, in the case and the number the sentence needs.
  DeepL, Google Cloud Advanced and Amazon take a glossary you made in their service, see their packages.
- What is translated already does not change by itself. Have the messages of a word translated again, but for what people
  wrote:

```bash
bin/console icu-i18n:sync --retranslate=checkout --retranslate="Acme Pay"
```

See [Glossary](https://github.com/EugeneErg/ICU-i18n-translator/blob/main/docs/providers.md#glossary) of the translator.

## In code

```php
use EugeneErg\IcuI18nTranslator\Translator;

public function __construct(private Translator $translator) {}

$this->translator->translateMessage('{count, plural, one {# file} other {# files}}', ['count' => 3], 'ru', 'en');
```

`CatalogSync` (the work behind `icu-i18n:sync`) and `DbalStorage` are services too.

## Tables

`bin/console icu-i18n:install` creates the tables or brings them up to date, touching no other table;
`--dump-sql` prints the statements instead, for a Doctrine migration of yours.

## Development

```bash
composer check    # pint --test, phpstan (level max, strict rules) and phpunit
composer coverage
```

## Upgrading to 2.2

Translations are written in transactions: one that a person saves while a provider is still answering is not lost. The
table of the files has a new column, bring the tables up to date (or by a migration of yours, from `--dump-sql`):

```bash
bin/console icu-i18n:install
```

## Upgrading to 2.x

For `eugene-erg/icu-i18n-translator` 5: a sync of 400 keys makes tens of queries instead of thousands. The tables stay as
they were in 1.x.

- Update the providers and formats together with this package: `composer update "eugene-erg/*" -W`.
- A provider of your own has one method for texts, see
  [Upgrading to 5.x](https://github.com/EugeneErg/ICU-i18n-translator/blob/main/docs/upgrading.md#upgrading-to-5x) of the translator.
- The sync now says which translations were left out and fails: before, they were missing without a word.
- `CatalogSync::sync()` returns a `SyncResult`: what it returned is in its `files`.

## Supported versions

| Version | Since | Bug fixes | Security fixes |
|---|---|---|---|
| 2.x — LTS | 2026-12-22 | until 3.0 | until 2028-12-22 |
| 1.x | 2026-12-02 | — | until 2027-12-02 |

What the rows promise, and how to report a vulnerability: the [support policy](https://github.com/EugeneErg/.github/blob/main/SUPPORT.md) and the [security policy](https://github.com/EugeneErg/.github/blob/main/SECURITY.md).

What changed in each version: [releases](https://github.com/EugeneErg/symfony-icu-i18n-translator/releases).

## License

MIT
