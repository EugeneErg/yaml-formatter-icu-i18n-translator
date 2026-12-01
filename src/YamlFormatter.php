<?php

declare(strict_types=1);

namespace EugeneErg\YamlFormatterIcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Syntax\IcuSyntax;
use EugeneErg\IcuI18nTranslator\Syntax\MessageSyntaxInterface;
use EugeneErg\YamlFormatterIcuI18nTranslator\Exceptions\YamlFormatException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

use function is_array;
use function is_string;

use const PHP_INT_MAX;

/**
 * YAML translation files with ICU messages, as Symfony keeps them in
 * translations/messages+intl-icu.en.yaml:
 *
 *     cart:
 *         title: Cart
 *         items: '{count, plural, one {# item} other {# items}}'
 *     app.menu.open: Open
 *
 * Only plain data is read: objects and custom tags are refused, not built.
 * Keys keep their order and are not split at dots.
 */
final readonly class YamlFormatter implements FormatterInterface
{
    /**
     * @param MessageSyntaxInterface $syntax how the messages are written
     * @param int<1, max> $indent spaces per level
     */
    public function __construct(
        private MessageSyntaxInterface $syntax = new IcuSyntax(),
        private int $indent = 4,
    ) {
    }

    public function languages(): FileLanguages
    {
        return FileLanguages::One;
    }

    public function parse(string $content, string $locale): TranslationFile
    {
        try {
            $data = Yaml::parse($content, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (ParseException $exception) {
            throw new YamlFormatException('Invalid YAML: ' . $exception->getMessage(), previous: $exception);
        }

        if ($data === null) {
            return TranslationFile::single($locale, new FilePathContainer()); // an empty file
        }

        if (!is_array($data)) {
            throw new YamlFormatException('A translation file is a YAML mapping.');
        }

        return TranslationFile::single($locale, $this->container($data, '', $locale));
    }

    public function format(TranslationFile $file): string
    {
        $tree = $file->first();

        if ($tree->children === []) {
            return "{}\n";
        }

        return Yaml::dump($this->data($tree, $file->firstLocale()), PHP_INT_MAX, $this->indent, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
    }

    /**
     * @param array<mixed> $data
     */
    private function container(array $data, string $path, string $locale): FilePathContainer
    {
        $children = [];

        foreach ($data as $key => $value) {
            $key = (string) $key;
            $children[$key] = match (true) {
                is_string($value) => $this->message($value, $path . $key, $locale),
                is_array($value) => $this->container($value, $path . $key . '.', $locale),
                default => throw new YamlFormatException(
                    "\"{$path}{$key}\": a value is a message (quote it if it looks like a number) or a group, not " . get_debug_type($value) . '.',
                ),
            };
        }

        return new FilePathContainer($children);
    }

    private function message(string $text, string $key, string $locale): Message
    {
        try {
            return new Message($this->syntax->toIcu($text, $locale));
        } catch (TranslatorExceptionInterface $exception) {
            throw new YamlFormatException("\"{$key}\": {$exception->getMessage()}", previous: $exception);
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private function data(FilePathContainer $container, string $locale): array
    {
        return array_map(
            fn (FilePathContainer|Message $child): array|string => $child instanceof FilePathContainer
                ? $this->data($child, $locale)
                : $this->syntax->fromIcu($child->types, $locale),
            $container->children,
        );
    }
}
